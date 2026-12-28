<?php

namespace modules\author_custom_fields;

use WpunitTester;

class AuthorCustomFieldsCapabilitiesCest
{
    public function _before(WpunitTester $I)
    {
        get_role('administrator')->add_cap('ppma_manage_custom_fields');
    }

    public function _after(WpunitTester $I)
    {
        wp_set_current_user(0);
    }

    public function manageCustomFieldsCapability_isNotRegisteredAsAPostMetaCapability(WpunitTester $I)
    {
        $adminId = $I->factory('an administrator')->user->create(['role' => 'administrator']);
        $incorrectUsageMessages = [];
        $captureIncorrectUsage = static function ($function, $message) use (&$incorrectUsageMessages) {
            if ($function === 'map_meta_cap') {
                $incorrectUsageMessages[] = $message;
            }
        };

        add_action('doing_it_wrong_run', $captureIncorrectUsage, 10, 2);
        wp_set_current_user($adminId);

        $I->assertTrue(current_user_can('ppma_manage_custom_fields'));

        remove_action('doing_it_wrong_run', $captureIncorrectUsage, 10);
        $I->assertSame([], $incorrectUsageMessages);
    }

    public function customFieldsPostType_requiresManageCustomFieldsCapability(WpunitTester $I)
    {
        $postType = get_post_type_object('ppmacf_field');
        $authorId = $I->factory('an author')->user->create(['role' => 'author']);
        $adminId = $I->factory('an administrator')->user->create(['role' => 'administrator']);
        $postId = wp_insert_post(
            [
                'post_type'   => 'ppmacf_field',
                'post_title'  => 'Capability test field',
                'post_status' => 'publish',
            ]
        );

        wp_set_current_user($authorId);
        $I->assertFalse(current_user_can($postType->cap->create_posts));
        $I->assertFalse(current_user_can('edit_post', $postId));
        $I->assertFalse(current_user_can('delete_post', $postId));

        wp_set_current_user($adminId);
        $I->assertTrue(current_user_can($postType->cap->create_posts));
        $I->assertTrue(current_user_can('edit_post', $postId));
        $I->assertTrue(current_user_can('delete_post', $postId));
    }
}
