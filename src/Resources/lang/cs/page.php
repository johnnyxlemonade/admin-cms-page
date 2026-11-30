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
        'name' => 'Stránky',
        'description' => 'Správa hierarchických stránek webu.',
    ],

    'templates' => [
        'default' => 'Obecná stránka',
    ],

    'actions' => [
        'create' => 'Přidat stránku',
        'move_up' => 'Posunout nahoru',
        'move_down' => 'Posunout dolů',
        'reordered' => 'Pořadí stránky bylo změněno',
        'delete' => 'Smazat',
        'restore' => 'Obnovit',
        'assign_owner' => 'Předat vlastnictví',
        'assign_owner_submit' => 'Předat',
        'owner_assigned' => 'Vlastnictví stránky bylo předáno',
        'deleted' => 'Stránka byla smazána',
        'restored' => 'Stránka byla obnovena jako koncept',
    ],

    'fields' => [
        'locale' => 'Jazyk',
        'title' => 'Název stránky',
        'title_help' => 'Název zobrazovaný na veřejné stránce a v administraci.',
        'summary' => 'Úvodní text',
        'summary_help' => 'Krátké shrnutí stránky, které může šablona použít ve veřejném zobrazení.',
        'content' => 'Obsah',
        'content_help' => 'Hlavní obsah stránky zobrazovaný podle vybrané šablony.',
        'thumbnail' => 'Hlavní obrázek',
        'parent' => 'Nadřazená stránka',
        'parent_help' => 'Určuje umístění stránky v hierarchii webu.',
        'sort_order' => 'Pořadí mezi sourozenci',
        'template' => 'Šablona stránky',
        'template_help' => 'Určuje způsob zobrazení obsahu na veřejném webu.',
        'publication_state' => 'Stav publikace',
        'published_at' => 'Publikováno od',
        'created_by' => 'Vytvořil',
        'created_at' => 'Vytvořeno',
        'updated_by' => 'Naposledy upravil',
        'updated_at' => 'Aktualizováno',
        'deleted_by' => 'Smazal',
        'deleted_at' => 'Smazáno',
        'owner' => 'Vlastník',
    ],

    'list' => [
        'title' => 'Stránky',
        'description' => 'Správa hierarchie stránek webu',
        'search' => 'Hledat ve stránkách…',
        'loading' => 'Načítání stránek…',
        'empty' => 'Zatím zde nejsou žádné stránky',
        'active' => 'Aktivní',
        'deleted' => 'Smazané',
        'untitled_locale' => 'Bez názvu ({locale})',
        'structural_context' => 'Chybí překlad ({locale})',
        'structural_context_state' => 'Strukturální kontext',
    ],

    'filters' => [
        'status' => 'Stav',
        'all_statuss' => 'Všechny stavy',
        'state' => 'Publikace',
        'all_states' => 'Všechny stavy publikace',
        'locale' => 'Jazyk',
        'all_locales' => 'Všechny jazyky',
        'parent' => 'Nadřazená stránka',
        'all_parents' => 'Všechny nadřazené stránky',
    ],

    'editor' => [
        'template_none' => 'Bez šablony',
        'title' => 'Upravit stránku',
        'publication' => 'Publikace',
        'ownership' => 'Autorství a vlastnictví',
        'root' => 'Bez nadřazené stránky',
        'template_unavailable' => 'šablona není dostupná',
        'thumbnail' => [
            'title' => 'Náhledový obrázek',
            'help' => 'Obrázek se použije jako hlavní náhled stránky.',
        ],
        'locale' => [
            'label' => 'Jazykové verze',
            'existing_translation' => 'Existující překlad',
            'new_translation' => 'Nový překlad',
            'disabled' => 'Neaktivní jazyk',
        ],
        'tabs' => [
            'content' => 'Obsah',
            'settings' => 'Nastavení',
        ],
        'sections' => [
            'content' => 'Obsah stránky',
            'content_help' => 'Základní informace a obsah stránky',
            'settings' => 'Hierarchie a šablona',
            'settings_help' => 'Umístění stránky ve struktuře webu a výběr šablony',
            'gallery_help' => 'Obrázky přiřazené k záznamu',
            'attachments_help' => 'Soubory ke stažení a další dokumenty',
            'publication_help' => 'Stav zveřejnění a datum publikace',
            'ownership_help' => 'Historie záznamu a správa vlastníka',
            'thumbnail_help' => 'Hlavní náhled stránky v přehledech a odkazech',
        ],
        'created' => 'Stránka byla vytvořena',
        'updated' => 'Stránka byla uložena',
    ],

    'validation' => [
        'locale_invalid' => 'Zvolený jazyk není aktivní',
        'title_required' => 'Název je povinný',
        'title_max_length' => 'Název může mít nejvýše 180 znaků',
        'url_required' => 'Před publikováním musí mít stránka canonical URL',
        'page_title_max_length' => 'Titulek prohlížeče může mít nejvýše 180 znaků',
        'meta_description_max_length' => 'Meta description může mít nejvýše 255 znaků',
        'keywords_max_length' => 'Klíčová slova mohou mít nejvýše 180 znaků',
        'sort_order_invalid' => 'Pořadí musí být nezáporné celé číslo',
        'template_invalid' => 'Vyberte platnou šablonu stránky',
        'publication_invalid' => 'Stav publikace není platný',
        'published_at_invalid' => 'Datum publikace není platné',
        'owner_invalid' => 'Vybraný vlastník neexistuje nebo byl odstraněn',
        'not_found' => 'Stránka neexistuje',
        'parent_invalid' => 'Zvolená nadřazená stránka neexistuje',
        'parent_cycle' => 'Stránku nelze přesunout pod sebe ani jejího potomka',
        'parent_locale_route_missing' => 'Nadřazená stránka nemá URL v tomto jazyce',
        'parent_not_published' => 'Nejprve publikujte nadřazenou stránku v tomto jazyce',
        'unpublish_has_published_children' => 'Nejprve zrušte publikaci podřízených stránek',
        'delete_has_children' => 'Nejprve přesuňte nebo smažte podřízené stránky',
        'route_inconsistent' => 'Podstrom stránky obsahuje nekonzistentní URL',
        'save_failed' => 'Stránku se nepodařilo uložit',
    ],

    'confirm' => [
        'delete' => 'Opravdu chcete tuto stránku smazat?',
        'restore' => 'Opravdu chcete tuto stránku obnovit jako koncept?',
    ],

    'audit' => [
        'events' => [
            'created' => 'Vytvořena stránka',
            'updated' => 'Upravena stránka',
            'translation_created' => 'Přidána jazyková mutace stránky',
            'published' => 'Publikována stránka',
            'unpublished' => 'Zrušeno publikování stránky',
            'reordered' => 'Změněno pořadí stránky',
            'deleted' => 'Smazána stránka',
            'restored' => 'Obnovena stránka jako koncept',
            'owner_transferred' => 'Předáno vlastnictví stránky',
        ],
    ],

    'permissions' => [
        'view' => 'Zobrazit stránky',
        'view_own' => 'Zobrazit vlastní stránky',
        'create' => 'Vytvářet stránky',
        'edit' => 'Upravovat stránky',
        'edit_own' => 'Upravovat vlastní stránky',
        'publish' => 'Publikovat stránky',
        'publish_own' => 'Publikovat vlastní stránky',
        'delete' => 'Mazat stránky',
        'delete_own' => 'Mazat vlastní stránky',
        'restore' => 'Obnovovat stránky',
        'restore_own' => 'Obnovovat vlastní stránky',
        'assign_owner' => 'Předávat vlastnictví stránek',
    ],
];
