<?php

declare(strict_types=1);

use UAMSWeb\AdminColumns\ListActions;
use UAMSWeb\AdminColumns\ListScreen;
use UAMSWeb\AdminColumns\Views;

final class ColumnEditTest extends WP_Ajax_UnitTestCase
{
    public function test_save_requires_the_revision_presented_to_the_editor(): void
    {
        $author = self::factory()->user->create(['role' => 'author']);
        self::assertIsInt($author);
        wp_set_current_user($author);
        $post = self::factory()->post->create(['post_author' => $author, 'post_title' => 'Before']);
        self::assertIsInt($post);

        $original = Views::clean([
            'title' => 'Example view',
            'screen' => 'post',
            'columns' => [
                ['kind' => 'builtin', 'source' => 'title', 'edit' => true],
                ['kind' => 'builtin', 'source' => 'slug', 'edit' => true],
            ],
        ]);
        $reordered = $original;
        $reordered['columns'] = array_reverse($original['columns']);
        self::assertTrue(Views::save(['example' => $reordered]));

        $column = array_key_first(ListScreen::column_map('example', $original['columns']));
        $payload = [
            'nonce' => wp_create_nonce(ListActions::EDIT),
            'screen' => 'post',
            'view' => 'example',
            'column' => $column,
            'ids' => (string) $post,
            'phase' => 'save',
            'value' => 'After',
        ];

        $stale = $this->submit($payload + ['revision' => ListScreen::revision($original)]);
        self::assertFalse($stale['success']);
        self::assertSame('Before', get_post_field('post_title', $post));

        $current = $this->submit($payload + ['revision' => ListScreen::revision($reordered)]);
        self::assertTrue($current['success']);
        self::assertSame('After', get_post_field('post_title', $post));
    }

    /**
     * @param  array<string, ?string>  $fields
     * @return array<string, mixed>
     */
    private function submit(array $fields): array
    {
        $_POST = $fields;
        $this->_last_response = '';
        try {
            $this->_handleAjax(ListActions::EDIT);
        } catch (WPAjaxDieContinueException) {
            // WordPress terminates a normal JSON response with wp_die().
        }

        return $this->read_response();
    }

    /** @return array<string, mixed> */
    private function read_response(): array
    {
        $response = json_decode($this->_last_response, true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($response);

        return $response;
    }
}
