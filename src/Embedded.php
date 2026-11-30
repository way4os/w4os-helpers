<?php

declare(strict_types=1);

namespace W4OS\Helpers;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Slim\Factory\ServerRequestCreatorFactory;
use Slim\ResponseEmitter;
use W4OS\Engine\Models\Grid;
use W4OS\Helpers\Http\Action\Engine;
use W4OS\Helpers\Http\Action\Site;

/**
 * The helpers inside a site (a CMS that bundles them): they answer what they have a route for, and decline the rest, which the site
 * then answers its own way (its page for what is not found). Alone (public/index.php), they answer everything, their own 404 too.
 *
 *     if (Embedded::serve(fn (string $nick) => $grid)) {
 *         exit;   // answered, and what waited for the answer is done
 *     }
 *     // not theirs: nothing was sent, the site goes on
 */
final class Embedded
{
    /**
     * Answer the request of this process with the helpers of a grid when it is theirs, then do what waits for the answer (a
     * simulator that registered is read, the tasks that are due run). Not theirs (an address they have no route for): nothing
     * is sent.
     *
     * @param \Closure(string):?Grid $grids finds the grid by its nick (App::create())
     * @param ?ServerRequestInterface $request the request (default: the one of this process)
     * @param ?\Closure(ResponseInterface):void $send sends the answer (default: to the client of this process)
     * @return bool whether the helpers answered
     */
    public static function serve(\Closure $grids, ?ServerRequestInterface $request = null, ?\Closure $send = null): bool
    {
        // What the application holds to send its answer whole is given up when it declines
        $held = ob_get_level();
        $app = App::create($grids);
        $response = $app->handle($request ?? ServerRequestCreatorFactory::create()->createServerRequestFromGlobals());
        if (Site::declined()) {
            while (ob_get_level() > $held && ob_end_clean()) {
            }

            return false;
        }
        ($send ?? static function (ResponseInterface $response): void {
            (new ResponseEmitter())->emit($response);
        })($response);
        Engine::finish();

        return true;
    }

    /**
     * The tasks of a grid that are due (its search: the snapshots of the regions read, their traffic; its events, its guide, its
     * health), for a site to run on its own schedule (its cron): the helpers run them after they answer, but a site may have no
     * visit of theirs for long. The scheduler decides what is due.
     *
     *     add_action('w4os_tasks', fn () => Embedded::tasks($grid));
     */
    public static function tasks(Grid $grid): void
    {
        Engine::scheduler($grid)->tick();
    }

    /**
     * Whether an address of the site is the helpers' (answers()): under the prefix of the helpers the site is set with, when the
     * grid sets a helper there (an address it gives, its config or its running grid; never one of the defaults of the engine).
     */
    public static function serves(Grid $grid, string $path, string $prefix): bool
    {
        $configured = [];
        foreach ($grid->addresses(true) as $key => $url) {
            in_array($grid->service($key)?->source(), [null, 'default'], true) || $configured[] = $url;
        }

        return self::answers($path, $prefix, $configured);
    }

    /**
     * Whether the helpers a site bundles answer an address of the site: under the prefix of the helpers it is set with (the path
     * of `url`), when one of the addresses the grid sets for its helpers is under it; never the engine API under it. Any other
     * address is the site's (its pages, or its 404): the helpers never take a route that is not theirs.
     *
     * @param string $prefix the address or the path of the helpers the site is set with
     * @param list<string> $configured the addresses the grid sets for its services
     */
    public static function answers(string $path, string $prefix, array $configured): bool
    {
        $prefix = '/' . trim((string) parse_url($prefix, PHP_URL_PATH), '/');
        $under = fn(string $path) => $path === $prefix || str_starts_with($path, "$prefix/");
        if ($prefix === '/' || !$under($path) || self::isApi($path, $prefix)) {
            return false;
        }
        foreach ($configured as $url) {
            if ($under('/' . ltrim((string) parse_url($url, PHP_URL_PATH), '/'))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether an address of the site is the engine API under the base of the helpers (/helpers/api...): never theirs to answer, the
     * engine alone serves its API, at its own address.
     */
    public static function isApi(string $path, string $base): bool
    {
        $api = rtrim((string) parse_url($base, PHP_URL_PATH), '/') . '/api';

        return $path === $api || str_starts_with($path, "$api/");
    }

    /**
     * The HTML of a block of the helpers, made here for a grid; null for a name that is no block.
     *
     * @param array<string,mixed> $args
     * @param ?bool $unavailable set to whether the block could not be made for now (a database of the grid that cannot be reached)
     */
    public static function block(Grid $grid, string $name, array $args = [], ?bool &$unavailable = null): ?string
    {
        $unavailable = false;
        if (Block\Blocks::name($name) === null) {
            return null;
        }
        $view = new View\View(dirname(__DIR__) . '/templates');
        $html = $view->block((string) Block\Blocks::name($name), $grid, $args);
        $unavailable = $view->unavailable();

        return $html;
    }

    /**
     * A block and the notices to the visitor its rendering gave (View::notify()), for the zone of messages of the site; one the
     * helpers could not make for now is a BlockUnavailable, with their reason.
     *
     * @param array<string,mixed> $args
     * @return ?array{html: string, notices: list<array{level: string, text: string}>}
     * @throws \W4OS\Views\BlockUnavailable when the helpers could not make it for now
     */
    public static function rendered(Grid $grid, string $name, array $args = []): ?array
    {
        $html = self::block($grid, $name, $args, $unavailable);
        $notices = View\View::notices();
        // A block that could not be made for now (a database of the grid that cannot be reached): its reason, the error notice
        if ($unavailable) {
            $reasons = array_column(array_filter($notices, static fn(array $notice): bool => ($notice['level'] ?? '') === 'error'), 'text');
            throw new \W4OS\Views\BlockUnavailable($reasons !== [] ? implode(' ', $reasons) : 'the helpers cannot make it for now', \W4OS\Views\Failure::status(503));
        }

        return $html === null ? null : ['html' => $html, 'notices' => $notices];
    }
}
