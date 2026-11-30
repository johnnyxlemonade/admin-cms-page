<?php

declare(strict_types=1);

/*
 * This file is part of the Lemonade Framework.
 *
 * (c) Jan Mudrak <honzamudrak@gmail.com>
 *
 * This source file is licensed under the Apache License, Version 2.0.
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

return [
    'module' => [
        'name' => 'Pages',
        'description' => 'Manage hierarchical website pages.',
    ],

    'templates' => [
        'default' => 'General page',
    ],

    'actions' => [
        'create' => 'Add page',
        'move_up' => 'Move up',
        'move_down' => 'Move down',
        'reordered' => 'Page order changed',
        'delete' => 'Delete',
        'restore' => 'Restore',
        'assign_owner' => 'Transfer ownership',
        'assign_owner_submit' => 'Transfer',
        'owner_assigned' => 'Page ownership transferred',
        'deleted' => 'Page deleted',
        'restored' => 'Page restored as draft',
    ],

    'fields' => [
        'locale' => 'Language',
        'title' => 'Page title',
        'title_help' => 'The title shown on the public page and in the administration.',
        'summary' => 'Summary',
        'summary_help' => 'A short page summary that the template may use in the public view.',
        'content' => 'Content',
        'content_help' => 'The main page content displayed according to the selected template.',
        'thumbnail' => 'Thumbnail',
        'parent' => 'Parent page',
        'parent_help' => 'Determines the page’s position in the website hierarchy.',
        'sort_order' => 'Sibling order',
        'template' => 'Page template',
        'template_help' => 'Determines how the content is displayed on the public website.',
        'publication_state' => 'Publication state',
        'published_at' => 'Published from',
        'created_by' => 'Created by',
        'created_at' => 'Created',
        'updated_by' => 'Last updated by',
        'updated_at' => 'Updated',
        'deleted_by' => 'Deleted by',
        'deleted_at' => 'Deleted',
        'owner' => 'Owner',
    ],

    'list' => [
        'title' => 'Pages',
        'description' => 'Manage the website page hierarchy',
        'search' => 'Search pages…',
        'loading' => 'Loading pages…',
        'empty' => 'There are no pages yet',
        'active' => 'Active',
        'deleted' => 'Deleted',
        'untitled_locale' => 'Untitled ({locale})',
        'structural_context' => 'Missing translation ({locale})',
        'structural_context_state' => 'Structural context',
    ],

    'filters' => [
        'status' => 'Status',
        'all_statuss' => 'All statuses',
        'state' => 'State',
        'all_states' => 'All states',
        'locale' => 'Language',
        'all_locales' => 'All languages',
        'parent' => 'Parent page',
        'all_parents' => 'All parent pages',
    ],

    'editor' => [
        'template_none' => 'No template',
        'title' => 'Edit page',
        'publication' => 'Publication',
        'ownership' => 'Authorship and ownership',
        'root' => 'No parent',
        'template_unavailable' => 'template is unavailable',
        'thumbnail' => [
            'title' => 'Preview image',
            'help' => 'The image is used as the primary preview for this page.',
        ],
        'locale' => [
            'label' => 'Language versions',
            'existing_translation' => 'Existing translation',
            'new_translation' => 'New translation',
            'disabled' => 'Disabled language',
        ],
        'tabs' => [
            'content' => 'Content',
            'settings' => 'Settings',
        ],
        'sections' => [
            'content' => 'Page content',
            'content_help' => 'Basic page information and content',
            'settings' => 'Hierarchy and template',
            'settings_help' => 'Page placement in the website structure and template selection',
            'gallery_help' => 'Images assigned to the record',
            'attachments_help' => 'Downloadable files and other documents',
            'publication_help' => 'Publication status and publishing date',
            'ownership_help' => 'Record history and owner management',
            'thumbnail_help' => 'Primary page preview in listings and links',
        ],
        'created' => 'Page created',
        'updated' => 'Page saved',
    ],

    'validation' => [
        'locale_invalid' => 'The selected language is not enabled',
        'title_required' => 'Title is required',
        'title_max_length' => 'Title may not exceed 180 characters',
        'url_required' => 'The page needs a canonical URL before it can be published',
        'page_title_max_length' => 'Browser title may not exceed 180 characters',
        'meta_description_max_length' => 'Meta description may not exceed 255 characters',
        'keywords_max_length' => 'Keywords may not exceed 180 characters',
        'sort_order_invalid' => 'Sibling order must be a non-negative integer',
        'template_invalid' => 'Select a valid page template',
        'publication_invalid' => 'The publication state is invalid',
        'published_at_invalid' => 'The publication date is invalid',
        'owner_invalid' => 'The selected owner does not exist or has been removed',
        'not_found' => 'The page does not exist',
        'parent_invalid' => 'The selected parent does not exist',
        'parent_cycle' => 'A page cannot be moved below itself or one of its descendants',
        'parent_locale_route_missing' => 'The parent has no URL in this language',
        'parent_not_published' => 'Publish the parent page in this language first',
        'unpublish_has_published_children' => 'Unpublish the child pages first',
        'delete_has_children' => 'Move or delete child pages first',
        'route_inconsistent' => 'The page subtree contains inconsistent URLs',
        'save_failed' => 'The page could not be saved',
    ],

    'confirm' => [
        'delete' => 'Do you really want to delete this page?',
        'restore' => 'Do you really want to restore this page as a draft?',
    ],

    'audit' => [
        'events' => [
            'created' => 'Page created',
            'updated' => 'Page updated',
            'translation_created' => 'Page language version added',
            'published' => 'Page published',
            'unpublished' => 'Page unpublished',
            'reordered' => 'Page order changed',
            'deleted' => 'Page deleted',
            'restored' => 'Page restored as draft',
            'owner_transferred' => 'Page ownership transferred',
        ],
    ],

    'permissions' => [
        'view' => 'View pages',
        'view_own' => 'View own pages',
        'create' => 'Create pages',
        'edit' => 'Edit pages',
        'edit_own' => 'Edit own pages',
        'publish' => 'Publish pages',
        'publish_own' => 'Publish own pages',
        'delete' => 'Delete pages',
        'delete_own' => 'Delete own pages',
        'restore' => 'Restore pages',
        'restore_own' => 'Restore own pages',
        'assign_owner' => 'Transfer page ownership',
    ],
];
