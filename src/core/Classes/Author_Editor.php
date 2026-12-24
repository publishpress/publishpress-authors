<?php
/**
 * @package     MultipleAuthors
 * @author      PublishPress <help@publishpress.com>
 * @copyright   Copyright (C) 2018 PublishPress. All rights reserved.
 * @license     GPLv2 or later
 * @since       1.1.0
 */

namespace MultipleAuthors\Classes;

use MultipleAuthors\Classes\Legacy\Util;
use MultipleAuthors\Classes\Objects\Author;
use MultipleAuthors\Factory;
use WP_Error;

/**
 * Class Author_Editor
 *
 * Based on Bylines' class Byline_Editor.
 *
 * @package MultipleAuthors\Classes
 */
class Author_Editor
{

    const AUTHOR_EDITOR_DEFAULT_TAB = 'general';
    const GUEST_AUTHOR_ROLE = 'ppma_guest_author';

    /**
     * Customize the term table to look more like the users table.
     *
     * @param array $columns Columns to render in the list table.
     *
     * @return array
     */
    public static function filter_manage_edit_author_columns($columns)
    {
        // Reserve the description for internal use.
        if (isset($columns['description'])) {
            unset($columns['description']);
        }

        // Add our own columns too.
        $new_columns = [];
        foreach ($columns as $key => $title) {
            if ('name' === $key) {
                $new_columns['author_name']       = __('Display name publicly as', 'publishpress-authors');
                $new_columns['author_user_email'] = __('Email', 'publishpress-authors');
                $new_columns['author_type'] = __('Author Type', 'publishpress-authors');
            } else {
                $new_columns[$key] = $title;
            }
        }

        if (isset($new_columns['posts'])) {
            unset($new_columns['posts']);
        }

        return $new_columns;
    }

    /**
     * Set our custom name column as the primary column
     *
     * @return string
     */
    public static function filter_list_table_primary_column()
    {
        return 'author_name';
    }

    /**
     * Render and return custom column
     *
     * @param string $retval Value being returned.
     * @param string $column_name Name of the column.
     * @param int $term_id Term ID.
     */
    public static function filter_manage_author_custom_column($retval, $column_name, $term_id)
    {
        if ('author_name' === $column_name) {
            $author = Author::get_by_term_id($term_id);

            $retval = $author->get_avatar(32);
            $retval .= '<strong><a class="row-title" aria-label="' . esc_attr($author->display_name) . '" href="' . esc_url(get_edit_term_link(
                    $author->term_id,
                    'author'
                )) . '">' . esc_html($author->display_name) . '</a>';

            /*if (!$author->is_guest()) {
                $retval .= ' — <span class="post-state">' . __('User', 'publishpress-authors') . '</span>';
            } else {
                $retval .= ' — <span class="post-state">' . __(
                        'Guest Author',
                        'publishpress-authors'
                    ) . '</span>';
            }*/

            $retval .= '</strong>';

            // Inline edit data (quick edit)
            $retval .= '<div class="hidden" id="inline_' . $term_id . '">';
            $retval .= '<div class="name">' . esc_html($author->display_name) . '</div>';
            $retval .= '<div class="slug">' . esc_html($author->slug) . '</div>';
            $retval .= '<div class="parent">0</div></div>';
        } elseif ('author_user_email' === $column_name) {
            $author = Author::get_by_term_id($term_id);
            if ($author->user_email) {
                $retval = '<a href="' . esc_url('mailto:' . $author->user_email) . '">' . esc_html(
                        $author->user_email
                    ) . '</a>';
            }
        } elseif ('author_type' === $column_name) {
            $author = Author::get_by_term_id($term_id);

            if (is_object($author) && isset($author->roles) && !empty($author->roles) && in_array('ppma_guest_author', $author->roles)) {
                $retval = __('Guest Author With User Account', 'publishpress-authors');
            } elseif (is_object($author) && isset($author->roles) && !empty($author->roles) && !in_array('ppma_guest_author', $author->roles)) {
                $retval = __('Registered Author With User Account', 'publishpress-authors');
            } else {
                $retval = __('Guest Author With No User Account', 'publishpress-authors');
            }
        }

        return $retval;
    }

    /**
     * Add "Create author" and "Edit author" links for users
     *
     * @param array $actions Existing user action links.
     * @param WP_User $user User object.
     *
     * @return array
     */
    public static function filter_user_row_actions($actions, $user)
    {
        if (is_network_admin()
            || !current_user_can(get_taxonomy('author')->cap->manage_terms)) {
            return $actions;
        }

        // Over hide the string Edit
        if (isset($actions['edit'])) {
            $actions['edit'] = str_replace(
                '>Edit<',
                '>' . __('Edit User', 'publishpress-authors') . '<',
                $actions['edit']
            );
        }

        $new_actions = [];
        $author      = Author::get_by_user_id($user->ID);

        foreach ($actions as $key => $action) {
            $new_actions[$key] = $action;

            if ($key === 'edit') {
                if ($author) {
                    $link                       = get_edit_term_link($author->term_id, 'author');
                    $new_actions['edit-author'] = '<a href="' . esc_url($link) . '">' . esc_html__(
                            'Edit Author Profile',
                            'publishpress-authors'
                        ) . '</a>';
                } else {
                    $args                         = [
                        'action'  => 'author_create_from_user',
                        'user_id' => $user->ID,
                        'nonce'   => wp_create_nonce('author_create_from_user' . $user->ID),
                    ];
                    $link                         = add_query_arg(
                        array_map('rawurlencode', $args),
                        admin_url('admin-ajax.php')
                    );
                    $new_actions['create-author'] = '<a href="' . esc_url($link) . '">' . esc_html__(
                            'Create Author Profile',
                            'publishpress-authors'
                        ) . '</a>';
                }
            }
        }

        return $new_actions;
    }

    /**
     * Add "Edit user" links for authors mapped to user
     *
     * @param array $actions Existing user action links.
     * @param WP_Term $author_term Author term object.
     *
     * @return array
     */
    public static function filter_author_row_actions($actions, $author_term)
    {
        if (is_network_admin()
            || !current_user_can('edit_users')) {
            return $actions;
        }

        if (isset($actions['inline hide-if-no-js'])) {
            unset($actions['inline hide-if-no-js']);
        }

        // Override the string Edit
        if (isset($actions['edit'])) {
            $actions['edit'] = str_replace(
                '>Edit<',
                '>' . __('Edit Author Profile', 'publishpress-authors') . '<',
                $actions['edit']
            );
        }

        $author = Author::get_by_term_id($author_term->term_id);

        if (!empty($author->user_id)) {
            $new_actions = [];

            foreach ($actions as $key => $action) {
                $new_actions[$key] = $action;

                if ($key === 'edit') {
                    $link                     = get_edit_user_link($author->user_id);
                    $new_actions['edit-user'] = '<a href="' . esc_url($link) . '">' . esc_html__(
                            'Edit User',
                            'publishpress-authors'
                        ) . '</a>';
                }
            }

            $actions = $new_actions;
        }

        return $actions;
    }

    /**
     * Render fields tabs for the author profile editor
     *
     * @param WP_Term $term Author term being edited.
     */
    public static function action_author_edit_form_fields_tab($term)
    {
        $author = Author::get_by_term_id($term->term_id);

        /**
         * Filter the fields tabs on the Author's profile.
         *
         * @param array $tabs
         * @param Author $author
         *
         * @return array
         */
        $fields_tabs  = apply_filters('multiple_authors_author_fields_tabs', self::get_fields_tabs($author), $author);

        echo '<h2 class="ppma-editor-tabs nav-tab-wrapper">';

        foreach ($fields_tabs as $key => $args) {
            $active_tab = ($key === self::AUTHOR_EDITOR_DEFAULT_TAB) ? ' nav-tab-active' : '';
        ?>
        <a data-tab="<?php echo esc_attr($key); ?>"
            class="<?php echo esc_attr('tab-link nav-tab' . $active_tab ); ?>"
            href="#"
            >
            <?php echo esc_html($args['label']); ?>
        </a>
        <?php
        }
        echo '</h2>';
    }

    /**
     * Render fields for the author profile editor
     *
     * @param WP_Term $term Author term being edited.
     */
    public static function action_author_edit_form_fields($term)
    {
        $author = Author::get_by_term_id($term->term_id);

        /**
         * Filter the fields on the Author's profile.
         *
         * @param array $fields
         * @param Author $author
         *
         * @return array
         */
        $fields = apply_filters('multiple_authors_author_fields', self::get_fields($author), $author);

        foreach ($fields as $key => $args) {
            $args['key']   = $key;
            $args['value'] = $author->$key;
            echo self::get_rendered_author_partial($args); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        }
        //add validation modal
        Utils::loadThickBoxModal('ppma-required-field-thickbox-botton', 500, 150);

        wp_nonce_field('author-edit', 'author-edit-nonce');
    }

    /**
     * Get the fields tabs to be rendered in the author editor
     *
     * @param Author $author Author to be rendered.
     *
     * @return array
     */
    public static function get_fields_tabs($author)
    {
        $fields_tabs = [
            'general'     => [
                'label'    => __('General', 'publishpress-authors'),
            ],
            'image'  => [
                'label' => __('Avatar', 'publishpress-authors'),
            ],
        ];

        /**
         * Customize fields tabs presented in the author editor.
         *
         * @param array $fields_tabs Existing fields tabs to display.
         * @param Author $author Author to be rendered.
         */
        $fields_tabs = apply_filters('authors_editor_fields_tabs', $fields_tabs, $author);

        return $fields_tabs;
    }

    /**
     * Get the fields to be rendered in the author editor
     *
     * @param Author $author Author to be rendered.
     *
     * @return array
     */
    public static function get_fields($author)
    {
        $legacyPlugin = Factory::getLegacyPlugin();
        $enable_guest_author_user = $legacyPlugin->modules->multiple_authors->options->enable_guest_author_user === 'yes';
        $author_categories = get_ppma_author_categories(['category_status' => 1]);
        $author_category_options = [];
        if (empty($author_categories)) {
            $author_category_options['author'] = esc_html__('Author', 'publishpress-authors');
        } else {
            foreach ($author_categories as $author_category) {
                $author_category_options[$author_category['id']] = $author_category['category_name'];
            }
        }

        $author_boxes_opt_out = $legacyPlugin->modules->multiple_authors->options->author_boxes_opt_out === 'yes';
        $fields = [
            'user_id'     => [
                'label'    => esc_html__('Registered User', 'publishpress-authors'),
                'type'     => 'ajax_user_select',
                'sanitize' => 'intval',
                'tab'      => 'general',
                'requirement' => !$enable_guest_author_user ? 'required' : ''
            ],
            'description' => [
                'label'    => esc_html__('Biographical Info', 'publishpress-authors'),
                'type'     => 'textarea',
                'sanitize' => 'wp_kses_post',
                'tab'      => 'general',
            ],
            'first_name'  => [
                'label' => esc_html__('First Name', 'publishpress-authors'),
                'type'  => 'text',
                'tab'   => 'general',
            ],
            'last_name'   => [
                'label' => esc_html__('Last Name', 'publishpress-authors'),
                'type'  => 'text',
                'tab'   => 'general',
            ],
            'user_email'  => [
                'label'       => esc_html__('Email', 'publishpress-authors'),
                'type'        => 'email',
                'tab'         => 'general',
                'show_in_rest' => 'off',
            ],
            'avatar'      => [
                'label'       => __('Avatar Source', 'publishpress-authors'),
                'type'        => 'avatar',
                'sanitize'    => 'intval',
                'tab'         => 'image',
                'options'     => [
                    'gravatar'     => [
                        'label'         => __('Default Avatar', 'publishpress-authors'),
                        'description'   => sprintf(
                                            esc_html__(
                                                '(Uses the %1$s Email field %2$s to find the Gravatar account if default avatar is not uploaded in Authors Settings)',
                                                'publishpress-authors'
                                            ),
                                            '<a href="#" class="ppma-image-general-author-focus">', '</a>'
                                        )
                    ],
                    'custom_image'  => [
                        'label'         => __('Custom image', 'publishpress-authors'),
                    ],
                ],
            ],
            'avatar_alt'  => [
                'label'       => esc_html__('Alternative Text', 'publishpress-authors'),
                'type'        => 'textarea',
                'sanitize'    => [self::class, 'sanitizeAvatarAlt'],
                'tab'         => 'image',
                'description' => esc_html__(
                    'Describe the avatar. Leave blank to use the Media Library alternative text or author name.',
                    'publishpress-authors'
                ),
            ],
            'avatar_decorative' => [
                'label'       => esc_html__('Decorative Image', 'publishpress-authors'),
                'type'        => 'checkbox',
                'tab'         => 'image',
                'description' => esc_html__(
                    'Use empty alternative text when this avatar is decorative.',
                    'publishpress-authors'
                ),
            ],
            'user_url'    => [
                'label'    => esc_html__('Website', 'publishpress-authors'),
                'type'     => 'url',
                'sanitize' => 'esc_url_raw',
                'tab'      => 'general',
            ],
            'author_category'    => [
                'label'    => esc_html__('Author Category', 'publishpress-authors'),
                'description' => esc_html__('Select the default Category for this Author. This will be used when the Author is added to new posts.', 'publishpress-authors'),
                'type'     => 'select',
                'options'  => $author_category_options,
                'sanitize' => 'intval',
                'tab'      => 'general',
            ],
            'exclude_author'    => [
                'label'    => esc_html__('Do not show this profile publicly', 'publishpress-authors'),
                'type'     => 'checkbox',
                'sanitize' => 'sanitize_text_field',
                'tab'      => 'general',
            ],
        ];

        if (!$author_boxes_opt_out) {
            unset($fields['exclude_author']);
        }

        /**
         * Customize fields presented in the author editor.
         *
         * @param array $fields Existing fields to display.
         * @param Author $author Author to be rendered.
         */
        $fields = apply_filters('authors_editor_fields', $fields, $author);

        //Move author_category to the bottom if not filtered out
        if (isset($fields['author_category'])) {
            $author_category_field = [
                'author_category' => $fields['author_category']
            ];
            unset($fields['author_category']);
            $fields = array_merge($fields, $author_category_field);
        }
        if (isset($fields['exclude_author'])) {
            $exclude_author_field = [
                'exclude_author' => $fields['exclude_author']
            ];
            unset($fields['exclude_author']);
            $fields = array_merge($fields, $exclude_author_field);
        }

        return $fields;
    }

    /**
     * Sanitize avatar alternative text.
     *
     * @param string $value Alternative text.
     *
     * @return string
     */
    public static function sanitizeAvatarAlt($value)
    {
        return mb_substr(sanitize_text_field($value), 0, 500);
    }

    /**
     * Get a rendered field partial
     *
     * @param array $args Arguments to render in the partial.
     */
    private static function get_rendered_author_partial($args)
    {
        $defaults = [
            'type'        => 'text',
            'tab'         => self::AUTHOR_EDITOR_DEFAULT_TAB,
            'options'     => [],
            'value'       => '',
            'label'       => '',
            'requirement' => '',
            'description' => '',
        ];
        $args      = array_merge($defaults, $args);
        $key       = 'authors-' . $args['key'];
        $tab_class = 'ppma-tab-content ppma-' . $args['tab'] . '-tab';
        $tab_style = ($args['tab'] === self::AUTHOR_EDITOR_DEFAULT_TAB) ? '' : 'display:none;';
        if ($args['requirement'] === 'required') {
            $required  = true;
            $tab_class .= ' required-tab form-required';
        } else {
            $required  = false;
        }
        // Field types without a single form control the row label can point at.
        $labelable     = !in_array($args['type'], ['image', 'avatar', 'button_group'], true);
        $aria_required = $required ? ' aria-required="true"' : '';
        ob_start();
        ?>
        <tr
            class="<?php echo esc_attr('form-field term-' . $key . '-wrap '. $tab_class); ?>"
            data-tab="<?php echo esc_attr($args['tab']); ?>"
            style="<?php echo esc_attr($tab_style); ?>"
            >
            <th scope="row">
                <?php if (!empty($args['label'])) : ?>
                    <?php if ($labelable) : ?>
                        <label for="<?php echo esc_attr($key); ?>"><?php echo esc_html($args['label']); ?></label>
                    <?php else : ?>
                        <label><?php echo esc_html($args['label']); ?></label>
                    <?php endif; ?>
                    <?php if ($required) : ?>
                        <span class="required" aria-hidden="true">*</span>
                        <span class="screen-reader-text"><?php esc_html_e('(required)', 'publishpress-authors'); ?></span>
                    <?php endif; ?>
                <?php endif; ?>
            </th>
            <td>
                <?php
                if ('image' === $args['type']) :
                    $author_image = wp_get_attachment_image_url($args['value'], 'thumbnail');
                    ?>
                    <div class="author-image-field-wrapper">
                        <div class="author-image-field-container">
                            <?php if ($author_image) : ?>
                                <img src="<?php echo esc_url($author_image); ?>" alt=""/>
                            <?php endif; ?>
                        </div>
                        <p class="hide-if-no-js">
                            <a class="select-author-image-field <?php echo $author_image ? 'hidden' : ''; ?>" href="#">
                                <?php esc_html_e('Select image', 'publishpress-authors'); ?>
                            </a>
                            <a class="delete-author-image-field <?php echo !$author_image ? 'hidden' : ''; ?>"
                               href="#">
                                <?php esc_html_e('Remove this image', 'publishpress-authors'); ?>
                            </a>
                        </p>
                        <input name="<?php echo esc_attr($key); ?>" class="author-image-field-id" type="hidden"
                               value="<?php echo esc_attr($args['value']); ?>"/>
                    </div>
                <?php
                elseif ('avatar' === $args['type']) :

                    $author_image = wp_get_attachment_image_url($args['value'], 'thumbnail');
                    $avatar_options = $args['options'];

                    if ($author_image) {
                        $checked_option    = 'custom_image';
                        $image_field_style = '';
                    } else {
                        $checked_option    = 'gravatar';
                        $image_field_style = 'display:none;';
                    }
                    ?>

                    <fieldset>
                    <legend class="screen-reader-text"><?php echo esc_html($args['label']); ?></legend>
                    <?php foreach ($avatar_options as $avatar_option_key => $avatar_option_data) { ?>
                        <p>
                            <input name="<?php echo esc_attr($key.'-options'); ?>" type="radio"
                                value="<?php echo esc_attr($avatar_option_key); ?>"
                                id="<?php echo esc_attr($avatar_option_key.'-'.$key.'-options'); ?>"
                                <?php checked($avatar_option_key, $checked_option); ?> />

                            <label for="<?php echo esc_attr($avatar_option_key.'-'.$key.'-options'); ?>">
                                <?php echo esc_html($avatar_option_data['label']); ?>
                                <?php if (isset($avatar_option_data['description'])) : ?>
                                    <span class="description"><?php echo $avatar_option_data['description']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
                                <?php endif; ?>
                            </label>
                        </p>
                    <?php } ?>
                    </fieldset>

                    <div class="author-image-field-wrapper" style="<?php echo esc_attr($image_field_style); ?>">
                        <div class="author-image-field-container">
                            <?php if ($author_image) : ?>
                                <img src="<?php echo esc_url($author_image); ?>" alt=""/>
                            <?php endif; ?>
                        </div>
                        <p class="hide-if-no-js">
                            <a class="select-author-image-field <?php echo $author_image ? 'hidden' : ''; ?>" href="#">
                                <?php _e('Select image', 'publishpress-authors'); ?>
                            </a>
                            <a class="delete-author-image-field <?php echo !$author_image ? 'hidden' : ''; ?>"
                               href="#">
                                <?php _e('Remove this image', 'publishpress-authors'); ?>
                            </a>
                        </p>
                        <input name="<?php echo esc_attr($key); ?>" class="author-image-field-id" type="hidden"
                               value="<?php echo esc_attr($args['value']); ?>"/>
                    </div>
                <?php elseif ('textarea' === $args['type']) : ?>
                    <textarea
                            name="<?php echo esc_attr($key); ?>"
                            id="<?php echo esc_attr($key); ?>"<?php echo $aria_required; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>><?php echo esc_textarea($args['value']); ?></textarea>
                <?php
                elseif ('ajax_user_select' === $args['type']) :
                    $user = !empty($args['value']) ? get_user_by('id', $args['value']) : false;
                    ?>
                    <select data-nonce="<?php echo esc_attr(wp_create_nonce('authors-user-search')); ?>"
                            id="<?php echo esc_attr($key); ?>"<?php echo $aria_required; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                            placeholder="<?php esc_attr_e('Select a user', 'publishpress-authors'); ?>"
                            class="authors-select2-user-select" name="<?php echo esc_attr($key); ?>" style="width: 95%">
                        <option></option>
                        <?php if ($user) : ?>
                            <option value="<?php echo (int)$user->ID; ?>"
                                    selected="selected"><?php echo esc_html($user->display_name); ?></option>
                        <?php endif; ?>
                    </select>
                <?php elseif ('button_group' === $args['type']) :
                    $button_options = $args['options'];
                    $selected_button = !empty($args['value']) ? $args['value'] : 'existing_user'
                    ?>
                    <div class="ppma-group-wrap">
                        <div class="ppma-button-group">
                            <?php
                            $group_description = '';
                            foreach ($button_options as $group => $group_option) :
                                $group_option_style = $group === $selected_button ? '' : 'display: none;';
                                $group_description .= '<p class="ppma-button-description description '. esc_attr($group) .'" style="'. $group_option_style .'">'. $group_option['description'] .'</p>';
                            ?>
                                <label class="<?php echo $group === $selected_button ? 'selected' : ''; ?>">
                                    <input type="radio" name="<?php echo esc_attr($key); ?>" value="<?php echo esc_attr($group); ?>" <?php checked($group, $selected_button) ?>>
                                    <?php echo esc_attr($group_option['label']); ?>
                                </label>
                            <?php endforeach; ?>
                        </div>
                        <?php echo $group_description; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                    </div>
                <?php elseif ('wysiwyg' === $args['type']) : ?>
                    <?php wp_editor($args['value'], $key, self::get_wysiwyg_editor_settings($key)); ?>
                <?php elseif ('checkbox' === $args['type']) :
                    $checked = !empty($args['value']);
                    ?>
                    <input name="<?php echo esc_attr($key); ?>" type="<?php echo esc_attr($args['type']); ?>"
                           id="<?php echo esc_attr($key); ?>" value="1" <?php checked($checked, true); ?>/>

                <?php elseif ('select' === $args['type']) :
                    ?>
                    <select name="<?php echo esc_attr($key); ?>" id="<?php echo esc_attr($key); ?>"<?php echo $aria_required; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
                    <?php foreach ($args['options'] as $option_value => $option_text) :
                     ?>
                        <option value="<?php echo esc_attr($option_value); ?>" <?php selected($option_value, $args['value']); ?>><?php echo esc_html($option_text); ?></option>
                    <?php endforeach; ?>
                    </select>
                <?php else : ?>
                    <input name="<?php echo esc_attr($key); ?>" type="<?php echo esc_attr($args['type']); ?>"
                           id="<?php echo esc_attr($key); ?>" value="<?php echo esc_attr($args['value']); ?>"<?php echo $aria_required; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>/>
                <?php endif; ?>

                <?php if (!empty($args['description'])) : ?>
                    <p class="description"><?php echo esc_html($args['description']); ?></p>
                <?php endif; ?>
            </td>
        </tr>
        <?php
        return ob_get_clean();
    }

    public static function action_edit_terms($term_id, $taxonomy, $args = [])
    {
        if ('author' !== $taxonomy
            || empty($_POST['author-edit-nonce'])
            || !is_user_logged_in()
            || !wp_verify_nonce(sanitize_key($_POST['author-edit-nonce']), 'author-edit')
            || !isset($_POST['authors-user_email'])) {
            return;
        }

        $author               = Author::get_by_term_id($term_id);
        $user_id              = !empty($_POST['authors-user_id']) ? (int)$_POST['authors-user_id'] : 0;
        $user                 = !empty($user_id) ? get_user_by('id', $user_id) : false;
        $new_author_email     = (is_a($user, 'WP_User') && (int)$author->user_id !== $user_id)
            ? sanitize_email($user->user_email)
            : sanitize_email($_POST['authors-user_email']);
        $current_author_email = sanitize_email($author->user_email);

        if ($new_author_email === $current_author_email) {
            return;
        }

        $email_validation = Author_Utils::validate_author_email_available($new_author_email, $user_id);

        if (is_wp_error($email_validation)) {
            self::add_author_editor_error($email_validation->get_error_message());

            wp_die(
                esc_html($email_validation->get_error_message()),
                esc_html__('Author email error', 'publishpress-authors'),
                ['back_link' => true]
            );
        }
    }

    /**
     * Get settings for WYSIWYG author fields.
     *
     * @param string $field_key Rendered field key.
     *
     * @return array
     */
    private static function get_wysiwyg_editor_settings($field_key)
    {
        if ($field_key !== 'authors-description') {
            return [];
        }

        return [
            'wpautop' => false,
            'tinymce' => [
                'wpautop' => false,
            ],
        ];
    }

    /**
     * Handle saving of term meta
     *
     * @param int $term_id ID for the term being edited.
     */
    public static function action_edited_author($term_id)
    {
        if (empty($_POST['author-edit-nonce'])
            || !is_user_logged_in()
            || !wp_verify_nonce(sanitize_key($_POST['author-edit-nonce']), 'author-edit')) {
            return;
        }
        $author = Author::get_by_term_id($term_id);
        $updated_args = [];
        $saved_description = null;

        $user_id = false;
        $user    = false;
        if (isset($_POST['authors-user_id']) && !empty($_POST['authors-user_id'])) {
            $user_id = (int)$_POST['authors-user_id'];
            $user = get_user_by('id', $user_id);
            if (!is_a($user, 'WP_User')) {
                $user = false;
                $user_id = false;
            }
        }

        /**
         * Make sure current user is set as user ID if user does not
         * have capability to edit other authors/users.
         *
         * Note: Only administrators can edit administrator accounts if setting is enabled.
         */
        if ($user && (int)$user_id !== get_current_user_id()) {
            // Only administrators can edit administrators if setting is enabled
            if (in_array('administrator', $user->roles)) {
                $legacyPlugin = Factory::getLegacyPlugin();
                $allow_admin_edit = isset($legacyPlugin->modules->multiple_authors->options->allow_admin_edit_admin_profiles)
                    && $legacyPlugin->modules->multiple_authors->options->allow_admin_edit_admin_profiles === 'yes';

                if (!current_user_can('manage_options') || !$allow_admin_edit) {
                    $user_id = false;
                    $user = false;
                }
            }
            // Check if the user lacks the necessary capabilities and prevent the user update
            elseif (!current_user_can(get_taxonomy('author')->cap->manage_terms)
                    || !current_user_can('edit_user', $user_id)) {
                $user_id = false;
                $user = false;
            }
        }

        if ($user) {
            $updated_args['ID'] = $user_id;
        }

        if ($user && (int)$author->user_id !== (int)$user_id) {
            $_POST['authors-user_email'] = $user->user_email;
        }

        $skip_email_update = false;
        if (isset($_POST['authors-user_email'])) {
            $new_author_email     = sanitize_email($_POST['authors-user_email']);
            $current_author_email = sanitize_email($author->user_email);

            if ($new_author_email !== $current_author_email) {
                $email_validation = Author_Utils::validate_author_email_available($new_author_email, $user_id);

                if (is_wp_error($email_validation)) {
                    $skip_email_update = true;
                    self::add_author_editor_error($email_validation->get_error_message());
                } else {
                    $email_user_id = !empty($new_author_email) ? email_exists($new_author_email) : false;

                    if ($user_id && (empty($email_user_id) || (int)$email_user_id !== (int)$user_id)) {
                        Author_Utils::unlink_author_from_user($term_id);

                        $user_id      = false;
                        $user         = false;
                        $updated_args = [];
                    }
                }
            }
        }

        foreach (self::get_fields($author) as $key => $args) {
            if (!isset($_POST['authors-' . $key]) && $args['type'] !== 'checkbox') {
                continue;
            }
            if ($skip_email_update && $key === 'user_email') {
                continue;
            }
            $sanitize = isset($args['sanitize']) ? $args['sanitize'] : 'sanitize_text_field';
            if ($key == 'user_id') {
                $field_value = $user_id;
            } else {
                $field_value = isset($_POST['authors-' . $key]) ? $sanitize($_POST['authors-' . $key]) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
            }
            update_term_meta($term_id, $key, $field_value);
            if ($key === 'user_id') {
                Author::clear_cache();
            }
            if ($user_id && self::can_sync_author_field_to_user_meta($key)) {
                update_user_meta($user_id, $key, $field_value);
                // Don't route the bio through wp_update_user(): core's
                // pre_user_description filter (wp_filter_kses) strips block-level
                // HTML (<p>, headings, lists) that wp_kses_post above allows. The
                // update_user_meta() call just above already stored the correct value.
                if ($key === 'description') {
                    $saved_description = $field_value;
                } elseif (self::can_sync_author_field_to_user_account($key)) {
                    $updated_args[$key] = $field_value;
                }
            }

            if (in_array($args['type'], ['text', 'textarea'])) {
                /**
                 * Register strings for wpml translation
                 */
                do_action('wpml_register_single_string', 'PublishPress Authors', '#'.$term_id.' '.$args['label'], $sanitize($_POST['authors-' . $key]));
            }
        }

        // If there is a mapped user, make sure the author url (slug) is the same of the user.
        if ($user) {

            if (count($updated_args) > 1) {
                if (isset($_POST['name'])) {
                    $updated_args['display_name'] = sanitize_text_field($_POST['name']);
                }
                wp_update_user($updated_args);

                if (!is_null($saved_description)) {
                    update_user_meta($user_id, 'description', $saved_description);
                    update_term_meta($term_id, 'description', $saved_description);
                }
            }

            // Do they have the same slug and nicename?
            if ($author->slug !== $user->user_nicename) {
                global $wpdb;

                $wpdb->query(
                    $wpdb->prepare(
                        "UPDATE {$wpdb->terms} SET slug=%s WHERE term_id = %d",
                        $user->user_nicename,
                        $term_id
                    )
                );
            }
        }
    }

    /**
     * @param $user_id
     */
    public static function action_user_register($user_id)
    {
        $legacyPlugin = Factory::getLegacyPlugin();

        if (!isset($legacyPlugin->modules->multiple_authors)) {
            if (defined('WP_DEBUG') && WP_DEBUG) {
                error_log(
                    sprintf(
                        "[PublishPress Authors] Warning: Module multiple_authors not loaded. %s [user_id=\"%s\"]\n  - %s",
                        __METHOD__,
                        $user_id,
                        implode("\n  - ", wp_debug_backtrace_summary(null, 0, false))
                    )
                );
            }

            return;
        }

        $roles = (array)$legacyPlugin->modules->multiple_authors->options->author_for_new_users;

        // Check if we have any role selected to create an author for the new user.
        if (empty($roles)) {
            return;
        }

        $user = get_user_by('ID', $user_id);

        if (is_array($user->roles) && !empty(array_intersect($roles, $user->roles))) {
            // Create author for this user
            Author::create_from_user($user_id);
        }
    }

    public static function action_new_form_tag()
    {
        // Close the form tag.
        echo '>';

        $legacyPlugin = Factory::getLegacyPlugin();
        $enable_guest_author_user = $legacyPlugin->modules->multiple_authors->options->enable_guest_author_user === 'yes';
        $enable_guest_author_acount = $legacyPlugin->modules->multiple_authors->options->enable_guest_author_acount === 'yes';

        $author_type_options = [];
        $author_type_options['existing_user'] = [
            'label'   => esc_html__('Registered Author With User Account', 'publishpress-authors'),
            'description' => esc_html__('Create an author profile for a current user account. You can select users who are allowed to edit posts. This user will be able to update their profile.', 'publishpress-authors'),
        ];

        if ($enable_guest_author_acount) {
            $author_type_options['new_user'] = [
                'label'   => esc_html__('Guest Author With User Account', 'publishpress-authors'),
                'description' => esc_html__('Create an author profile and a linked user account. This account will be in the "Guest Author" role and will not be able to login to the WordPress dashboard or update their profile.', 'publishpress-authors'),
            ];
        }

        if ($enable_guest_author_user) {
            $author_type_options['guest_author'] = [
                'label'   => esc_html__('Guest Author With No User Account', 'publishpress-authors'),
                'description' => esc_html__('Create an author profile with no linked user account. This option is lightweight but may have compatibility issues with other themes and plugins.', 'publishpress-authors'),
            ];
        }
        ?>
        <div>
            <div class="form-field term-author_type-wrap">
                <label class="ppma-account-type"></label>
                <?php
                echo static::get_rendered_author_partial( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                    [
                        'type'        => 'button_group',
                        'value'       => '',
                        'key'         => 'author_type',
                        'options'     => $author_type_options,
                    ]
                );
            echo '</div>';
            ?>
            <div class="form-field term-author_email-wrap" style="display: none;">
                <label class="ppma-account-email" for="authors-author_email"><?php echo esc_html__('Author Email', 'publishpress-authors'); ?> <span class="required">*</span></label>
                <?php
                echo static::get_rendered_author_partial( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                    [
                        'type'        => 'email',
                        'value'       => '',
                        'key'         => 'author_email',
                    ]
                );
            echo '</div>';
            ?>
            <div class="form-field term-user_id-wrap">
                <label for="authors-new"><?php echo esc_html__('User Account', 'publishpress-authors'); ?> <span class="required">*</span></label>
                <?php
                echo static::get_rendered_author_partial( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                    [
                        'type'        => 'ajax_user_select',
                        'value'       => '',
                        'key'         => 'new',
                    ]
                );
            echo '</div>';

        // It is missing the end of the tag by purpose, because there is a hardcoded > after the action is called.
        echo '</div';
    }

    /**
     * Filter the term data before add to the database. Used to make sure authors and mapped users have the same name
     * and slug when inserting.
     *
     * @param $data
     * @param $taxonomy
     * @param $args
     *
     * @return array
     */
    public static function filter_insert_term_data($data, $taxonomy, $args)
    {
        if ($taxonomy !== 'author' || !isset($args['authors-new']) || empty($args['authors-new'])) {
            return $data;
        }

        $user_id = (int)$args['authors-new'];

        $user = get_user_by('id', $user_id);

        $data['slug'] = $user->user_nicename;

        return $data;
    }

    /**
     * Called after create an author to check if we need to get properties from user, in case we have a mapped user.
     *
     * @param $term_id
     */
    public static function action_created_author($term_id)
    {
        if (!isset($_POST['authors-new']) || empty($_POST['authors-new'])) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
            return;
        }

        Author::update_author_from_user($term_id, (int)$_POST['authors-new']); // phpcs:ignore WordPress.Security.NonceVerification.Missing
    }

    /**
     * Add bulk actions to the list of authors.
     *
     * @param $bulk_actions
     *
     * @return array
     */
    public static function filter_author_bulk_actions($bulk_actions)
    {
        $bulk_actions['update_mapped_author_data'] = __(
            'Sync author and user fields',
            'publishpress-authors'
        );
        $bulk_actions['convert_into_guest_author'] = __(
            'Convert to Guest Author With User Account',
            'publishpress-authors'
        );
        $bulk_actions['update_post_count'] = __(
            'Update post count',
            'publishpress-authors'
        );

        return $bulk_actions;
    }

    /**
     * Handle bulk actions from authors.
     *
     * @param string $redirect_to
     * @param string $do_action
     * @param array $terms_ids
     *
     * @return mixed
     */
    public static function handle_author_bulk_actions($redirect_to, $do_action, $terms_ids)
    {
        $bulkActions = [
            'update_mapped_author_data',
            'convert_into_guest_author',
            'update_post_count',
        ];

        if (empty($terms_ids) || !in_array($do_action, $bulkActions, true)) {
            return $redirect_to;
        }

        $updated = 0;
        $skipped = 0;

        foreach ($terms_ids as $term_id) {
            if ($do_action === 'update_mapped_author_data') {
                $author = Author::get_by_term_id($term_id);

                if (empty($author->user_id)) {
                    continue;
                }

                Author::update_author_from_user($term_id, $author->user_id);
            } elseif ($do_action === 'convert_into_guest_author') {
                if (!self::can_convert_author_into_guest_author($term_id)) {
                    $skipped++;
                    continue;
                }

                $result = Author::convert_into_guest_author($term_id);

                if (is_wp_error($result)) {
                    self::add_author_editor_error(self::get_convert_author_error_message($term_id, $result));
                    continue;
                }
            } elseif ($do_action === 'update_post_count') {
                wp_update_term_count($term_id, 'author');
            }

            $updated++;
        }

        $redirect_to = add_query_arg('bulk_update_author', $updated, $redirect_to);

        if ($skipped > 0) {
            $redirect_to = add_query_arg('bulk_skipped_author', $skipped, $redirect_to);
        }

        return $redirect_to;
    }

    /**
     * Get the message shown when an author can't be converted into a guest author with a user account.
     *
     * @param int $term_id Author term ID.
     * @param WP_Error $error Error from the user account creation or update.
     *
     * @return string
     */
    private static function get_convert_author_error_message($term_id, $error)
    {
        $author = Author::get_by_term_id($term_id);

        $message = sprintf(
            /* translators: 1: author name, 2: error message */
            __('"%1$s" was not converted. %2$s', 'publishpress-authors'),
            is_object($author) ? $author->display_name : $term_id,
            wp_strip_all_tags($error->get_error_message())
        );

        if (in_array($error->get_error_code(), ['existing_user_login', 'existing_user_email'], true)) {
            $message .= ' ' . __(
                'To use the existing user account, edit the author and select it in the "Registered User" field.',
                'publishpress-authors'
            );
        }

        return $message;
    }

    /**
     * Check whether the current user can change the role of an author's linked user account.
     *
     * @param int $term_id Author term ID.
     *
     * @return bool
     */
    private static function can_convert_author_into_guest_author($term_id)
    {
        $user_id = (int) get_term_meta($term_id, 'user_id', true);

        if ($user_id === 0) {
            return true;
        }

        if (!current_user_can('edit_user', $user_id)) {
            return false;
        }

        $user = get_user_by('id', $user_id);

        if (
            $user
            && in_array('administrator', (array) $user->roles, true)
            && !current_user_can('promote_users')
            && !current_user_can('manage_options')
        ) {
            return false;
        }

        return true;
    }

    /**
     * Show admin notices
     */
    public static function admin_notices()
    {
        $errors = self::get_author_editor_errors();

        foreach ($errors as $error) {
            echo '<div class="notice notice-error is-dismissible"><p>' . esc_html($error) . '</p></div>';
        }

        if (!empty($_REQUEST['bulk_update_author'])) {
            $count = (int)$_REQUEST['bulk_update_author'];

            echo '<div id="message" class="updated fade"><p>';

            if (empty($count)) {
                esc_html__('No authors were updated', 'publishpress-authors');
            } else {
                printf(
                        esc_html__('Updated %d authors', 'publishpress-authors'),
                        esc_html($count)
                );
            }

            echo '</p></div>';
        }

        if (!empty($_REQUEST['bulk_skipped_author'])) {
            $count = absint($_REQUEST['bulk_skipped_author']);
            $message = sprintf(
                _n(
                    'Skipped %d author because you do not have permission to change its linked user account.',
                    'Skipped %d authors because you do not have permission to change their linked user accounts.',
                    $count,
                    'publishpress-authors'
                ),
                number_format_i18n($count)
            );

            echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html($message) . '</p></div>';
        }
    }

    private static function add_author_editor_error($message)
    {
        $transient_key = self::get_author_editor_errors_transient_key();
        $errors        = get_transient($transient_key);

        if (!is_array($errors)) {
            $errors = [];
        }

        $errors[] = $message;

        set_transient($transient_key, $errors, MINUTE_IN_SECONDS);
    }

    private static function get_author_editor_errors()
    {
        $transient_key = self::get_author_editor_errors_transient_key();
        $errors        = get_transient($transient_key);

        delete_transient($transient_key);

        return is_array($errors) ? $errors : [];
    }

    private static function get_author_editor_errors_transient_key()
    {
        return 'ppma_author_editor_errors_' . get_current_user_id();
    }

    /**
     * Author term mapped limit validation
     *
     * @param string|WP_Error $term The term name to add, or a WP_Error object if there's an error.
     * @param string $taxonomy Taxonomy slug.
     *
     * @return array|WP_Error
     */
    public static function filter_pre_insert_term($term, $taxonomy)
    {
        if ($taxonomy === 'author' && !empty($_POST['action']) && $_POST['action'] === 'add-tag') {

            $legacyPlugin = Factory::getLegacyPlugin();
            $author_id = (int)$_POST['authors-new'];
            $enable_guest_author_user = $legacyPlugin->modules->multiple_authors->options->enable_guest_author_user === 'yes';
            $author_type = !empty($_POST['authors-author_type']) ? sanitize_text_field($_POST['authors-author_type']) : '';
            /**
             * Check if term with this user exist
             */
            if (isset($_POST['authors-new'])
                && (int)$_POST['authors-new'] > 0
            ) {
                $author    = Author::get_by_user_id($author_id);
                $remove_single_user_map_restriction = publishpress_authors_remove_single_user_map_restriction();

                if (!$remove_single_user_map_restriction
                    && $author
                    && is_object($author)
                    && isset($author->term_id)
                    && (int)$author->term_id > 0
                ) {
                    return new WP_Error(
                        'publishpress_authors_duplicate_mapped_user',
                        esc_html__(
                            'Sorry, this WordPress user is already mapped to another Author. By default, each user can only be connected to one Author profile.',
                            'publishpress-authors'
                        )
                    );
                }
            }

            if (empty($_POST['slug'])) {
                $slug = sanitize_title($_POST['tag-name']);
            } else {
                $slug = sanitize_title($_POST['slug']);
            }
            /**
             * Check if user with term slug already exists
             */
            $author_slug_user = get_user_by('slug', $slug);
            if ($author_slug_user
                && is_object($author_slug_user)
                && isset($author_slug_user->ID)
            ) {
                if ((! isset($_POST['authors-new']))
                    || ((int)$author_slug_user->ID != (int)$_POST['authors-new'])
                ) {
                    return new WP_Error(
                        'publishpress_authors_slug_exists',
                        esc_html__(
                            'An author with the name provided already exists.',
                            'publishpress-authors'
                        )
                    );
                }
            }

            /**
             * Check if author with term slug already exists
             */
            $author_slug_term = get_term_by('slug', $slug, $taxonomy);
            if (isset($_POST['authors-new'])
                && is_object($author_slug_term)
                && isset($author_slug_term->term_id)
            ) {
                return new WP_Error(
                    'publishpress_authors_slug_exists',
                    esc_html__(
                        'An author with the name provided already exists.',
                        'publishpress-authors'
                    )
                );
            }

            // create guest author user
            if ($author_type === 'new_user') {
                if (empty($_POST['authors-author_email'])) {
                    return new WP_Error(
                        'publishpress_authors_email_required',
                        esc_html__(
                            'An author email is required when creating new User Author.',
                            'publishpress-authors'
                        )
                    );
                } else {
                    $email_validation = Author_Utils::validate_author_email_available($_POST['authors-author_email']);

                    if (is_wp_error($email_validation)) {
                        return $email_validation;
                    }

                    self::ensure_guest_author_role();

                    // Add a restricted guest-author user. Do not pass request data through to role-sensitive keys.
                    $user_data = self::get_guest_author_user_data(
                        $slug,
                        sanitize_text_field($_POST['tag-name']),
                        sanitize_text_field($_POST['authors-author_email'])
                    );
                    $user_id = wp_insert_user($user_data);

                    if (is_wp_error($user_id)) {
                        return new WP_Error(
                            'publishpress_authors_new_user_error',
                            $user_id->get_error_message()
                        );
                    } else {
                        $author_id = $user_id;
                        $_POST['authors-new'] = $author_id;
                    }
                }
            }

            if ((!$enable_guest_author_user || $author_type === 'existing_user') && $author_id === 0) {
                return new WP_Error(
                    'publishpress_authors_mapped_user_required',
                    esc_html__(
                        'Registered User is required.',
                        'publishpress-authors'
                    )
                );
            }
        }

        return $term;
    }

    /**
     * Build the only user fields permitted when creating a guest-author account.
     *
     * @param string $user_login User login.
     * @param string $display_name Display name.
     * @param string $user_email User email.
     *
     * @return array
     */
    public static function get_guest_author_user_data($user_login, $display_name, $user_email)
    {
        return [
            'user_login'   => sanitize_user($user_login, true),
            'display_name' => sanitize_text_field($display_name),
            'user_email'   => sanitize_email($user_email),
            'user_pass'    => wp_generate_password(),
            'role'         => self::GUEST_AUTHOR_ROLE,
        ];
    }

    /**
     * Ensure the guest-author role exists before assigning it.
     *
     * @return void
     */
    public static function ensure_guest_author_role()
    {
        if (!get_role(self::GUEST_AUTHOR_ROLE)) {
            // phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.custom_role_add_role -- Required plugin role for guest authors.
            add_role(self::GUEST_AUTHOR_ROLE, 'Guest Author', []);
        }
    }

    /**
     * Check if an author field can be mirrored to WordPress user meta.
     *
     * @param string $field_name Author field name.
     *
     * @return bool
     */
    public static function can_sync_author_field_to_user_meta($field_name)
    {
        $field_name = (string)$field_name;

        if ($field_name === 'user_email') {
            return false;
        }

        return !self::is_sensitive_user_field($field_name);
    }

    /**
     * Check if an author field can be passed to wp_update_user().
     *
     * @param string $field_name Author field name.
     *
     * @return bool
     */
    public static function can_sync_author_field_to_user_account($field_name)
    {
        $allowed_fields = [
            'display_name',
            'first_name',
            'last_name',
            'nickname',
            'user_nicename',
            'user_url',
        ];

        return in_array($field_name, $allowed_fields, true);
    }

    /**
     * User fields that can mutate roles, auth state, or privileged account data.
     *
     * @param string $field_name Field name.
     *
     * @return bool
     */
    public static function is_sensitive_user_field($field_name)
    {
        global $wpdb;

        $field_name = strtolower((string)$field_name);

        $blocked_fields = [
            'role',
            'roles',
            'capabilities',
            'user_capabilities',
            $wpdb->prefix . 'capabilities',
            'user_login',
            'user_email',
            'user_pass',
            'user_activation_key',
            'user_status',
            'session_tokens',
            'default_password_nag',
        ];

        return in_array($field_name, $blocked_fields, true) || substr($field_name, -13) === '_capabilities';
    }
}
