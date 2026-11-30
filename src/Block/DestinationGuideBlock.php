<?php

declare(strict_types=1);

namespace W4OS\Helpers\Block;

use W4OS\Engine\Hypergrid\Destination;
use W4OS\Engine\Models\Grid;
use W4OS\Helpers\I18n;

/**
 * The destinations of the grid, by category, as the viewers' guide shows them: a card for each category (the picture of one of its
 * places, its name, how many), then a card for each destination (the picture of its parcel, its name), linked as the viewers open
 * it where it is shown (Links::to(): the engine's AUTO), a region named alone being one of the grid. One category is the guide itself. The
 * engine finds the pictures (Grid::guide()), the image of a title where there is none; the block shows them. A destination's card
 * does not say where it is: its picture takes the room. A category opens on the page of the guide (`guide_page`, the site's: the
 * block may be on another page, the home), else on the page shown. `include_hypergrid` off: this grid's destinations alone.
 */
final class DestinationGuideBlock implements Block
{
    public function data(Grid $grid, array $args = []): array
    {
        // The sections of the guide with their pictures, the engine's to find (Grid::guide())
        $data = ['title' => I18n::text('Destinations Guide')];
        try {
            // The hypergrid destinations left out when asked (include_hypergrid off): a block on the splash page, where they do not work
            $hypergrid = $args['include_hypergrid'] ?? true;
            $hypergrid = is_bool($hypergrid) ? $hypergrid : !in_array(strtolower(trim((string) $hypergrid)), ['false', '0', 'no', 'off'], true);
            $sections = $grid->guide(local: !$hypergrid);
        } catch (\W4OS\Engine\Exceptions\ChannelUnavailable $e) {
            Blocks::unreachable($e);

            return $data + ['unavailable' => true, 'items' => []];
        }
        // No destination: nothing to show, the title neither
        if ($sections === []) {
            return [];
        }
        $category = count($sections) === 1 ? array_key_first($sections) : ($args['category'] ?? null);
        $category = isset($sections[$category]) ? $category : null;
        $login = $grid->loginUrl();
        // The page a category opens on: the guide's, wherever the block is
        $page = trim((string) ($args['guide_page'] ?? ''));
        if ($category === null) {
            $items = [];
            foreach ($sections as $name => $section) {
                $count = count($section['destinations']);
                $items[] = [
                    'name' => $name,
                    'url' => $page . '?' . http_build_query(['category' => $name]),
                    'picture' => $section['picture'],
                    'data' => sprintf(I18n::plural('%s destination', '%s destinations', $count), $count),
                ];
            }

            return $data + ['items' => $items];
        }

        return $data + [
            // The title of the guide may be the page's: the category has its own heading
            'category' => $category,
            'items' => array_map(
                static fn(array $d): array => [
                    // What you go to, as the engine says it (Grid::card())
                    'name' => (string) ($d['title'] ?? $d['name']),
                    'url' => Links::to($at = $grid->place((string) $d['url']), $args),
                    'links' => Links::all($at),
                    'picture' => $d['picture'],
                ],
                $sections[$category]['destinations'],
            ),
            'back' => count($sections) > 1 ? ['url' => $page !== '' ? $page : '?', 'label' => I18n::text('Back to categories')] : null,
        ];
    }
}
