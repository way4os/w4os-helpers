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
}
