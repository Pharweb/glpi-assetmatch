<?php

/**
 * -------------------------------------------------------------------------
 * AssetMatch plugin for GLPI
 * -------------------------------------------------------------------------
 *
 * LICENSE
 *
 * This file is part of AssetMatch.
 *
 * AssetMatch is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * AssetMatch is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with AssetMatch. If not, see <https://www.gnu.org/licenses/>.
 * -------------------------------------------------------------------------
 * @copyright Copyright (C) 2026 AssetMatch contributors
 * @license   GPL-3.0-or-later https://www.gnu.org/licenses/gpl-3.0.html
 * -------------------------------------------------------------------------
 */

use GlpiPlugin\Assetmatch\Analysis;
use GlpiPlugin\Assetmatch\Anomaly;
use GlpiPlugin\Assetmatch\Licence;
use GlpiPlugin\Assetmatch\Mdm;
use GlpiPlugin\Assetmatch\Profile;
use GlpiPlugin\Assetmatch\Proposals;
use GlpiPlugin\Assetmatch\Report;
use GlpiPlugin\Assetmatch\Sessions;
use GlpiPlugin\Assetmatch\Settings;
use GlpiPlugin\Assetmatch\Shared;
use GlpiPlugin\Assetmatch\UserAccess;

/**
 * Plugin install and update process. Every step only adds what is missing,
 * which is how updates are applied.
 */
function plugin_assetmatch_install(): bool
{
    global $DB;

    $migration = new Migration(PLUGIN_ASSETMATCH_VERSION);
    $charset   = DBConnection::getDefaultCharset();
    $collation = DBConnection::getDefaultCollation();
    $key_sign  = DBConnection::getDefaultPrimaryKeySignOption();

    // Anomalies found by the analysis.
    $table = Anomaly::TABLE;
    if (!$DB->tableExists($table)) {
        $DB->doQuery("CREATE TABLE `$table` (
            `id` int {$key_sign} NOT NULL AUTO_INCREMENT,
            `entities_id` int {$key_sign} NOT NULL DEFAULT '0',
            `rule` varchar(40) NOT NULL DEFAULT '',
            `itemtype` varchar(100) NOT NULL DEFAULT '',
            `items_id` int {$key_sign} NOT NULL DEFAULT '0',
            `users_id` int {$key_sign} NOT NULL DEFAULT '0',
            `fingerprint` char(40) NOT NULL DEFAULT '',
            `severity` tinyint NOT NULL DEFAULT '2',
            `data` text,
            `state` varchar(16) NOT NULL DEFAULT 'open',
            `date_first` timestamp NULL DEFAULT NULL,
            `date_last` timestamp NULL DEFAULT NULL,
            `date_end` timestamp NULL DEFAULT NULL,
            `comment` text,
            `users_id_editor` int {$key_sign} NOT NULL DEFAULT '0',
            `tickets_id` int {$key_sign} NOT NULL DEFAULT '0',
            PRIMARY KEY (`id`),
            UNIQUE KEY `fingerprint` (`fingerprint`),
            KEY `entities_id` (`entities_id`),
            KEY `state` (`state`),
            KEY `item` (`itemtype`, `items_id`),
            KEY `users_id` (`users_id`),
            KEY `rule` (`rule`)
        ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation} ROW_FORMAT=DYNAMIC;");
    }

    // Exceptions: a rule that no longer applies to an item, whatever the situation.
    $table = Anomaly::EXCEPTIONS;
    if (!$DB->tableExists($table)) {
        $DB->doQuery("CREATE TABLE `$table` (
            `id` int {$key_sign} NOT NULL AUTO_INCREMENT,
            `entities_id` int {$key_sign} NOT NULL DEFAULT '0',
            `rule` varchar(40) NOT NULL DEFAULT '',
            `itemtype` varchar(100) NOT NULL DEFAULT '',
            `items_id` int {$key_sign} NOT NULL DEFAULT '0',
            `comment` text,
            `users_id` int {$key_sign} NOT NULL DEFAULT '0',
            `date_creation` timestamp NULL DEFAULT NULL,
            PRIMARY KEY (`id`),
            UNIQUE KEY `rule_item` (`rule`, `itemtype`, `items_id`),
            KEY `entities_id` (`entities_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation} ROW_FORMAT=DYNAMIC;");
    }

    // Journal of the actions (corrections, anomalies set aside, tickets).
    $table = Anomaly::ACTIONS;
    if (!$DB->tableExists($table)) {
        $DB->doQuery("CREATE TABLE `$table` (
            `id` int {$key_sign} NOT NULL AUTO_INCREMENT,
            `entities_id` int {$key_sign} NOT NULL DEFAULT '0',
            `anomalies_id` int {$key_sign} NOT NULL DEFAULT '0',
            `rule` varchar(40) NOT NULL DEFAULT '',
            `itemtype` varchar(100) NOT NULL DEFAULT '',
            `items_id` int {$key_sign} NOT NULL DEFAULT '0',
            `action` varchar(20) NOT NULL DEFAULT '',
            `before` text,
            `after` text,
            `comment` text,
            `users_id` int {$key_sign} NOT NULL DEFAULT '0',
            `date` timestamp NULL DEFAULT NULL,
            PRIMARY KEY (`id`),
            KEY `entities_id` (`entities_id`),
            KEY `item` (`itemtype`, `items_id`),
            KEY `date` (`date`)
        ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation} ROW_FORMAT=DYNAMIC;");
    }

    // Counters of each day, by entity (graphs).
    $table = Analysis::SNAPSHOTS;
    if (!$DB->tableExists($table)) {
        $DB->doQuery("CREATE TABLE `$table` (
            `id` int {$key_sign} NOT NULL AUTO_INCREMENT,
            `entities_id` int {$key_sign} NOT NULL DEFAULT '0',
            `date` date NOT NULL,
            `counters` text,
            PRIMARY KEY (`id`),
            UNIQUE KEY `entity_date` (`entities_id`, `date`),
            KEY `date` (`date`)
        ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation} ROW_FORMAT=DYNAMIC;");
    }

    // Settings by entity.
    $table = Settings::TABLE;
    if (!$DB->tableExists($table)) {
        $DB->doQuery("CREATE TABLE `$table` (
            `id` int {$key_sign} NOT NULL AUTO_INCREMENT,
            `entities_id` int {$key_sign} NOT NULL DEFAULT '0',
            `value` text,
            `users_id` int {$key_sign} NOT NULL DEFAULT '0',
            `date_mod` timestamp NULL DEFAULT NULL,
            PRIMARY KEY (`id`),
            UNIQUE KEY `entities_id` (`entities_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation} ROW_FORMAT=DYNAMIC;");
    }

    // MDM connections (0.3.0): Knox Manage (API) or a file exported from an MDM.
    $table = Mdm::CONNECTIONS;
    if (!$DB->tableExists($table)) {
        $DB->doQuery("CREATE TABLE `$table` (
            `id` int {$key_sign} NOT NULL AUTO_INCREMENT,
            `entities_id` int {$key_sign} NOT NULL DEFAULT '0',
            `is_recursive` tinyint NOT NULL DEFAULT '1',
            `name` varchar(255) NOT NULL DEFAULT '',
            `type` varchar(20) NOT NULL DEFAULT 'knox',
            `url` varchar(255) NOT NULL DEFAULT '',
            `login` varchar(255) NOT NULL DEFAULT '',
            `secret` text,
            `is_active` tinyint NOT NULL DEFAULT '1',
            `date_sync` timestamp NULL DEFAULT NULL,
            `last_count` int NOT NULL DEFAULT '0',
            `last_error` text,
            `date_error` timestamp NULL DEFAULT NULL,
            `date_creation` timestamp NULL DEFAULT NULL,
            `date_mod` timestamp NULL DEFAULT NULL,
            PRIMARY KEY (`id`),
            KEY `entities_id` (`entities_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation} ROW_FORMAT=DYNAMIC;");
    }

    // Devices read from the MDM.
    $table = Mdm::DEVICES;
    if (!$DB->tableExists($table)) {
        $DB->doQuery("CREATE TABLE `$table` (
            `id` int {$key_sign} NOT NULL AUTO_INCREMENT,
            `plugin_assetmatch_mdmconnections_id` int {$key_sign} NOT NULL DEFAULT '0',
            `entities_id` int {$key_sign} NOT NULL DEFAULT '0',
            `external_id` varchar(255) NOT NULL DEFAULT '',
            `imei` varchar(32) NOT NULL DEFAULT '',
            `serial` varchar(255) NOT NULL DEFAULT '',
            `model` varchar(255) NOT NULL DEFAULT '',
            `os` varchar(255) NOT NULL DEFAULT '',
            `phone` varchar(64) NOT NULL DEFAULT '',
            `user_text` varchar(255) NOT NULL DEFAULT '',
            `users_id` int {$key_sign} NOT NULL DEFAULT '0',
            `last_seen` timestamp NULL DEFAULT NULL,
            `data` text,
            `date_sync` timestamp NULL DEFAULT NULL,
            PRIMARY KEY (`id`),
            UNIQUE KEY `connection_device` (`plugin_assetmatch_mdmconnections_id`, `external_id`),
            KEY `entities_id` (`entities_id`),
            KEY `imei` (`imei`),
            KEY `serial` (`serial`)
        ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation} ROW_FORMAT=DYNAMIC;");
    }

    // 0.4.0 - Reconciliation proposals turned down: the same user is not proposed again for the asset.
    $table = Proposals::REJECTIONS;
    if (!$DB->tableExists($table)) {
        $DB->doQuery("CREATE TABLE `$table` (
            `id` int {$key_sign} NOT NULL AUTO_INCREMENT,
            `entities_id` int {$key_sign} NOT NULL DEFAULT '0',
            `itemtype` varchar(100) NOT NULL DEFAULT '',
            `items_id` int {$key_sign} NOT NULL DEFAULT '0',
            `kind` varchar(20) NOT NULL DEFAULT 'user',
            `users_id` int {$key_sign} NOT NULL DEFAULT '0',
            `users_id_editor` int {$key_sign} NOT NULL DEFAULT '0',
            `date_creation` timestamp NULL DEFAULT NULL,
            PRIMARY KEY (`id`),
            UNIQUE KEY `item_kind_value` (`itemtype`, `items_id`, `kind`, `users_id`),
            KEY `entities_id` (`entities_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation} ROW_FORMAT=DYNAMIC;");
    } elseif (!$DB->fieldExists($table, 'kind')) {
        // 0.4.1: proposals of a location too; users_id holds the proposed
        // location when kind = 'location'.
        $DB->doQuery("ALTER TABLE `$table`
            ADD `kind` varchar(20) NOT NULL DEFAULT 'user' AFTER `items_id`,
            DROP INDEX `item_user`,
            ADD UNIQUE KEY `item_kind_value` (`itemtype`, `items_id`, `kind`, `users_id`)");
    }

    // 0.5.0 - History of the sessions seen by the inventory agent (one line per asset, account and day).
    $table = Sessions::TABLE;
    if (!$DB->tableExists($table)) {
        $DB->doQuery("CREATE TABLE `$table` (
            `id` int {$key_sign} NOT NULL AUTO_INCREMENT,
            `entities_id` int {$key_sign} NOT NULL DEFAULT '0',
            `itemtype` varchar(100) NOT NULL DEFAULT '',
            `items_id` int {$key_sign} NOT NULL DEFAULT '0',
            `account` varchar(190) NOT NULL DEFAULT '',
            `users_id` int {$key_sign} NOT NULL DEFAULT '0',
            `day` date NOT NULL,
            PRIMARY KEY (`id`),
            UNIQUE KEY `item_account_day` (`itemtype`, `items_id`, `account`, `day`),
            KEY `users_id` (`users_id`),
            KEY `day` (`day`)
        ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation} ROW_FORMAT=DYNAMIC;");
    }

    // Accesses by person.
    $table = UserAccess::TABLE;
    if (!$DB->tableExists($table)) {
        $DB->doQuery("CREATE TABLE `$table` (
            `id` int {$key_sign} NOT NULL AUTO_INCREMENT,
            `users_id` int {$key_sign} NOT NULL DEFAULT '0',
            `part` varchar(40) NOT NULL DEFAULT '',
            `level` tinyint NOT NULL DEFAULT '0',
            `users_id_editor` int {$key_sign} NOT NULL DEFAULT '0',
            `date_mod` timestamp NULL DEFAULT NULL,
            PRIMARY KEY (`id`),
            UNIQUE KEY `user_part` (`users_id`, `part`)
        ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation} ROW_FORMAT=DYNAMIC;");
    }

    // Right of the plugin, given in full to the profiles that can change the
    // configuration of GLPI; addRight() leaves the profiles that already
    // have it as they are.
    foreach (Profile::getAllRights() as $right) {
        $migration->addRight($right['field'], $right['default'], ['config' => UPDATE]);
    }

    $migration->executeMigration();

    Licence::registerCron();
    Analysis::registerCron();
    Report::registerCron();

    return true;
}

/**
 * Plugin uninstall process: removes the tables, the right, the automatic
 * actions and the settings. Nothing is changed in the items of GLPI.
 */
function plugin_assetmatch_uninstall(): bool
{
    global $DB;

    foreach ([Anomaly::TABLE, Anomaly::EXCEPTIONS, Anomaly::ACTIONS, Analysis::SNAPSHOTS, Settings::TABLE, UserAccess::TABLE, Mdm::CONNECTIONS, Mdm::DEVICES, Proposals::REJECTIONS, Sessions::TABLE] as $table) {
        if ($DB->tableExists($table)) {
            $DB->doQuery("DROP TABLE `$table`");
        }
    }
    foreach (Profile::getAllRights() as $right) {
        ProfileRight::deleteProfileRights([$right['field']]);
    }
    $DB->delete('glpi_crontasks', ['itemtype' => [Licence::class, Analysis::class, Report::class]]);
    $DB->delete('glpi_configs', ['context' => 'plugin:assetmatch']);

    return true;
}

/**
 * An item purged from GLPI: its anomalies, exceptions and accesses go.
 */
function plugin_assetmatch_item_purge(CommonDBTM $item): void
{
    Anomaly::purgeItem($item::class, (int) $item->getID());
    Proposals::purgeItem($item::class, (int) $item->getID());
    Sessions::purgeItem($item::class, (int) $item->getID());
    if ($item instanceof User) {
        Shared::purgeUser((int) $item->getID());
    }
    if ($item instanceof User) {
        UserAccess::purgeUser((int) $item->getID());
        global $DB;

        $DB->delete(Anomaly::TABLE, ['itemtype' => 'User', 'items_id' => (int) $item->getID()]);
    }
}
