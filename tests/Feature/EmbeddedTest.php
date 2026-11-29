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

    test('answer only under the prefix of the helpers the site is set with, when the grid sets a helper there; never another route', function () {
        $configured = ['http://site.example.org/helpers/currency.php', 'http://site.example.org/search'];

        expect(Embedded::answers('/helpers/blocks/grid-info', '/helpers', $configured))->toBeTrue()
            ->and(Embedded::answers('/helpers/currency.php', 'http://site.example.org/helpers/', $configured))->toBeTrue()
            // Outside the prefix: the site's pages, even an address the grid sets for a helper (its search page here)
            ->and(Embedded::answers('/search', '/helpers', $configured))->toBeFalse()
            ->and(Embedded::answers('/helpers-faq', '/helpers', $configured))->toBeFalse()
            // No helper set by the grid under the prefix (our default addresses are not settings): the route is the site's
            ->and(Embedded::answers('/helpers/blocks/grid-info', '/helpers', ['http://site.example.org/search']))->toBeFalse()
            ->and(Embedded::answers('/helpers/blocks/grid-info', '/helpers', ['http://site.example.org/w4os-helpers/currency.php']))->toBeFalse()
            // No prefix set, or the engine API under it
            ->and(Embedded::answers('/helpers/blocks/grid-info', '', $configured))->toBeFalse()
            ->and(Embedded::answers('/', '/', $configured))->toBeFalse()
            ->and(Embedded::answers('/helpers/api/grids', '/helpers', $configured))->toBeFalse();
    });

    test('never gives the helpers an address of the engine API: the engine alone serves it', function () {
        expect(Embedded::isApi('/helpers/api', 'https://grid.example.org/helpers'))->toBeTrue()
            ->and(Embedded::isApi('/helpers/api/grids/demo/avatars', 'https://grid.example.org/helpers/'))->toBeTrue()
            ->and(Embedded::isApi('/helpers/apish', 'https://grid.example.org/helpers'))->toBeFalse()
            ->and(Embedded::isApi('/helpers/search', 'https://grid.example.org/helpers'))->toBeFalse()
            ->and(Embedded::isApi('/api/grids', 'https://grid.example.org/helpers'))->toBeFalse();
    });

    test('make a block of a grid here, and say one whose database cannot be reached is unavailable, with why, never an empty or missing answer', function () {
        $grid = Grid::at(helpers_environment(), sys_get_temp_dir() . '/demo');
        $motd = Embedded::rendered($grid, 'motd');

        expect($motd['html'] ?? '')->toContain('block')
            ->and(Embedded::rendered($grid, 'nothing'))->toBeNull()
            ->and(Embedded::block($grid, 'nothing'))->toBeNull();
    });
});
