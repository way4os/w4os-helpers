<?php

declare(strict_types=1);

/**
 * The helpers inside a site (a CMS that bundles them): they answer what they have a route for and decline the rest, which the site
 * then answers its own way (helpers_environment() of the suite, a grid in a folder).
 */

use Slim\Psr7\Factory\ServerRequestFactory;
use W4OS\Engine\Models\Grid;
use W4OS\Helpers\Embedded;

/** What the helpers inside a site do of a path: whether they took it, and what they sent. */
function embedded_get(string $path): array
{
    $grid = Grid::at(helpers_environment(), sys_get_temp_dir() . '/demo');
    $sent = null;
    $taken = Embedded::serve(
        static fn(string $nick) => $grid,
        (new ServerRequestFactory())->createServerRequest('GET', $path),
        static function (Psr\Http\Message\ResponseInterface $response) use (&$sent): void {
            $sent = $response;
        },
    );

    return [$taken, $sent];
}

describe('The helpers inside a site', function () {
    test('answer what they have a route for: their home, a block, what the grid says of itself', function () {
        [$home, $page] = embedded_get('/');
        [$block] = embedded_get('/blocks/motd');
        [$info, $said] = embedded_get('/get_grid_info');

        expect($home)->toBeTrue()
            ->and($page->getStatusCode())->toBe(200)
            ->and($block)->toBeTrue()
            ->and($info)->toBeTrue()
            ->and($said->getStatusCode())->toBe(200);
    });

    test('decline an address they have no route for, and send nothing: the site answers it, with its own page for what is not found', function () {
        [$taken, $sent] = embedded_get('/nothing-here');
        [$deeper, $other] = embedded_get('/wrong/');

        expect($taken)->toBeFalse()
            ->and($sent)->toBeNull()
            ->and($deeper)->toBeFalse()
            ->and($other)->toBeNull();
    });

    test('still answer what a viewer or a simulator calls, with the fault it reads, and what is theirs but missing', function () {
        // A service the grid does not have here: the fault of XML-RPC a simulator logs, never a page of the site
        [$taken, $sent] = embedded_get('/query.php');
        // A block that is none: theirs to say
        [$block, $missing] = embedded_get('/blocks/nothing');

        expect($taken)->toBeTrue()
            ->and($sent->getHeaderLine('Content-Type'))->toContain('text/xml')
            ->and($block)->toBeTrue()
            ->and($missing->getStatusCode())->toBe(404);
    });

    test('alone, they answer everything: their own 404 for an address they have no route for', function () {
        $answer = helpers_get(helpers_app(), '/nothing-here');

        expect($answer->getStatusCode())->toBe(404)
            ->and($answer->getHeaderLine('Content-Type'))->toContain('text/plain');
    });
});
