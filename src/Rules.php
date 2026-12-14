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

namespace GlpiPlugin\Assetmatch;

/**
 * Rules of the reconciliation: what each one detects, why it matters, how
 * to solve it, its default severity and the correction it offers.
 */
final class Rules
{
    public const LOW    = 1;
    public const MEDIUM = 2;
    public const HIGH   = 3;

    /** Rules whose anomalies are about a person, not an asset. */
    public const PEOPLE = ['multiple', 'accounts_closed'];

    /**
     * @return array<string, array{label: string, reason: string, solution: string, severity: int, objects: string, fix: string, delay?: bool, requires?: string, default_on?: bool}>
     */
    public static function all(): array
    {
        return [
            'user_mismatch' => [
                'label'    => __('Real user different from the assigned one', 'assetmatch'),
                'reason'   => __('The inventory agent sees another person logged on than the user assigned in GLPI, for longer than the threshold.', 'assetmatch'),
                'solution' => __('Assign the asset to the person who really uses it, or set an exception if it is shared.', 'assetmatch'),
                'severity' => self::MEDIUM,
                'objects'  => __('Computers, phones', 'assetmatch'),
                'fix'      => __('Assign to the detected user', 'assetmatch'),
                'delay'    => true,
            ],
            'no_user' => [
                'label'    => __('Asset in use without a user', 'assetmatch'),
                'reason'   => __('An asset in an active status has no user in GLPI: nobody is accountable for it.', 'assetmatch'),
                'solution' => __('Assign it to the detected user, or to the person who has it.', 'assetmatch'),
                'severity' => self::MEDIUM,
                'objects'  => __('Computers, phones', 'assetmatch'),
                'fix'      => __('Assign to the detected user', 'assetmatch'),
            ],
            'departed' => [
                'label'    => __('Equipment of a person who left', 'assetmatch'),
                'reason'   => __('The user of the item is disabled or deleted in GLPI, but the item is still in their name.', 'assetmatch'),
                'solution' => __('Get the equipment back, then remove the assignment and set the status chosen for equipment to recover.', 'assetmatch'),
                'severity' => self::HIGH,
                'objects'  => __('Computers, phones, SIM cards, lines', 'assetmatch'),
                'fix'      => __('Remove the assignment (status “to recover”)', 'assetmatch'),
            ],
            'location_mismatch' => [
                'label'    => __('Location different from the user’s', 'assetmatch'),
                'reason'   => __('The asset is in another location than the one of its user.', 'assetmatch'),
                'solution' => __('Check where the asset is, then align the location of the asset or of the user.', 'assetmatch'),
                'severity' => self::LOW,
                'objects'  => __('Computers, phones', 'assetmatch'),
                'fix'      => __('Give the asset the location of its user', 'assetmatch'),
            ],
            'sim_no_line' => [
                'label'    => __('SIM card without a line', 'assetmatch'),
                'reason'   => __('A SIM card placed in a device is not linked to any line: the number and the operator are unknown.', 'assetmatch'),
                'solution' => __('Link the SIM card to its line in the components of the device.', 'assetmatch'),
                'severity' => self::MEDIUM,
                'objects'  => __('SIM cards', 'assetmatch'),
                'fix'      => '',
            ],
            'line_no_sim' => [
                'label'    => __('Line without a SIM card', 'assetmatch'),
                'reason'   => __('No SIM card is linked to this line: it may be unused but still paid for.', 'assetmatch'),
                'solution' => __('Link the line to its SIM card, or end the line with the operator.', 'assetmatch'),
                'severity' => self::MEDIUM,
                'objects'  => __('Lines', 'assetmatch'),
                'fix'      => '',
            ],
            'sim_line_user' => [
                'label'    => __('Line and phone in the names of two people', 'assetmatch'),
                'reason'   => __('The SIM card of a phone is linked to a line whose user is not the user of the phone.', 'assetmatch'),
                'solution' => __('Align the user of the line on the user of the phone, or move the SIM card.', 'assetmatch'),
                'severity' => self::HIGH,
                'objects'  => __('Lines', 'assetmatch'),
                'fix'      => __('Give the line the user of the phone', 'assetmatch'),
            ],
            'sim_no_device' => [
                'label'    => __('SIM card with a line but in no device', 'assetmatch'),
                'reason'   => __('A SIM card linked to a line is placed in no device: it may be lost or forgotten in a drawer.', 'assetmatch'),
                'solution' => __('Find the SIM card and place it in its device in GLPI.', 'assetmatch'),
                'severity' => self::LOW,
                'objects'  => __('SIM cards', 'assetmatch'),
                'fix'      => '',
            ],
            'silent' => [
                'label'    => __('Silent asset', 'assetmatch'),
                'reason'   => __('An asset sent by the inventory agent has not been inventoried for longer than the threshold: it may be off, lost or out of use.', 'assetmatch'),
                'solution' => __('Check the asset and its agent, or set the status chosen for silent assets.', 'assetmatch'),
                'severity' => self::MEDIUM,
                'objects'  => __('Computers, phones', 'assetmatch'),
                'fix'      => __('Set the status chosen for silent assets', 'assetmatch'),
            ],
            'multiple' => [
                'label'    => __('Several assets of the same type', 'assetmatch'),
                'reason'   => __('A person has more assets of one type than the number allowed.', 'assetmatch'),
                'solution' => __('Get back the asset that is no longer used, or set an exception for this person.', 'assetmatch'),
                'severity' => self::LOW,
                'objects'  => __('People', 'assetmatch'),
                'fix'      => '',
            ],
            'accounts_closed' => [
                'label'    => __('Accounts closed, equipment still assigned', 'assetmatch'),
                'reason'   => __('Every account of the person is disabled in AccessLife, but computers, phones, SIM cards or lines are still in their name in GLPI.', 'assetmatch'),
                'solution' => __('Get the equipment back with the checklist of the follow-up, or disable the person in GLPI.', 'assetmatch'),
                'severity' => self::HIGH,
                'objects'  => __('People', 'assetmatch'),
                'fix'      => '',
                'requires' => 'accesslife',
            ],
            'naming' => [
                'label'    => __('Name not following the naming rule', 'assetmatch'),
                'reason'   => __('The name of the asset does not follow the naming rule set for its type, for example the last name of its user in capitals.', 'assetmatch'),
                'solution' => __('Rename the asset as the rule says, or check its user.', 'assetmatch'),
                'severity' => self::LOW,
                'objects'  => __('Computers, phones', 'assetmatch'),
                'fix'      => __('Rename to the expected name', 'assetmatch'),
            ],
            'mdm_missing' => [
                'label'    => __('Device in the MDM, missing in GLPI', 'assetmatch'),
                'reason'   => __('A device managed in the MDM matches no phone of GLPI (IMEI or serial number): it is outside the inventory.', 'assetmatch'),
                'solution' => __('Create its phone form in GLPI, or write its IMEI in the serial or inventory number of the existing form.', 'assetmatch'),
                'severity' => self::MEDIUM,
                'objects'  => __('MDM devices', 'assetmatch'),
                'fix'      => __('Create the phone form', 'assetmatch'),
                'requires' => 'mdm',
            ],
            'mdm_absent' => [
                'label'    => __('Phone of GLPI missing in the MDM', 'assetmatch'),
                'reason'   => __('A phone in use, in an entity covered by an MDM, is not managed in it: it escapes the remote management.', 'assetmatch'),
                'solution' => __('Enrol the phone in the MDM, or check its IMEI and serial number in GLPI.', 'assetmatch'),
                'severity' => self::MEDIUM,
                'objects'  => __('Phones', 'assetmatch'),
                'fix'      => '',
                'requires' => 'mdm',
            ],
            'duplicate_serial' => [
                'label'    => __('Same serial number on several forms', 'assetmatch'),
                'reason'   => __('Several forms of the same type have the same serial number: the asset is probably counted twice.', 'assetmatch'),
                'solution' => __('Merge or delete the duplicate form in GLPI.', 'assetmatch'),
                'severity' => self::HIGH,
                'objects'  => __('Computers, phones', 'assetmatch'),
                'fix'      => '',
            ],
            // 0.4.0
            'agent_outdated' => [
                'label'    => __('Inventory agent out of date', 'assetmatch'),
                'reason'   => __('The asset is inventoried by FusionInventory, no longer maintained, or by a GLPI Agent older than the minimum version set.', 'assetmatch'),
                'solution' => __('Install the current GLPI Agent on the asset; its inventory keeps the same form.', 'assetmatch'),
                'severity' => self::LOW,
                'objects'  => __('Computers, phones', 'assetmatch'),
                'fix'      => '',
            ],
            'generic_session' => [
                'label'    => __('Session on a generic account', 'assetmatch'),
                'reason'   => __('The agent sees a session on a shared Windows account (Utilisateur, Admin...): nobody can be identified as the user of the asset.', 'assetmatch'),
                'solution' => __('Give the person a named account, or set the asset as shared if it really is.', 'assetmatch'),
                'severity' => self::LOW,
                'objects'  => __('Computers', 'assetmatch'),
                'fix'      => '',
            ],
            // 0.5.0
            'network_location' => [
                'label'    => __('Location different from its network', 'assetmatch'),
                'reason'   => __('The address of the asset belongs to the network of another location than the one written in GLPI: it has probably moved.', 'assetmatch'),
                'solution' => __('Check where the asset is, then give it the location of its network, or correct the networks in the configuration.', 'assetmatch'),
                'severity' => self::LOW,
                'objects'  => __('Computers, phones', 'assetmatch'),
                'fix'      => __('Give the asset the location of its network', 'assetmatch'),
            ],
            // 0.5.1
            'duplicate_location' => [
                'label'    => __('Location created twice', 'assetmatch'),
                'reason'   => __('Several locations of GLPI have the same full name, often in two entities: assets and people are spread between them, and GLPI sees two different places.', 'assetmatch'),
                'solution' => __('Keep one of them: move its assets and people to it (Setup > Dropdowns > Locations), then delete the other. Until then, AssetMatch treats them as one place.', 'assetmatch'),
                'severity' => self::LOW,
                'objects'  => __('Locations', 'assetmatch'),
                'fix'      => '',
            ],
            'no_status' => [
                'label'    => __('Asset without a status', 'assetmatch'),
                'reason'   => __('The asset has no status in GLPI: nothing says whether it is in use, in stock or out of use.', 'assetmatch'),
                'solution' => __('Set its status, or add a rule in GLPI that sets the status of the assets created by the inventory.', 'assetmatch'),
                'severity' => self::LOW,
                'objects'  => __('Computers, phones', 'assetmatch'),
                'fix'      => __('Set the status chosen for assets without a status', 'assetmatch'),
            ],
            // 0.6.0
            'os_unsupported' => [
                'label'    => __('Windows out of support', 'assetmatch'),
                'reason'   => __('The computer runs a version of Windows that no longer gets security updates from Microsoft (Windows 7, 8.1, or 10 without the Extended Security Updates).', 'assetmatch'),
                'solution' => __('Upgrade it to Windows 11 if the hardware allows it, otherwise plan its replacement. For Windows 10 under Extended Security Updates, write their end date in the configuration.', 'assetmatch'),
                'severity' => self::MEDIUM,
                'objects'  => __('Computers', 'assetmatch'),
                'fix'      => '',
            ],
            // 0.8.0
            'inactive_seen' => [
                'label'    => __('Out of service but inventoried', 'assetmatch'),
                'reason'   => __('The asset has a status out of service (inactive, in stock...), but its agent sent an inventory recently: it is in use, and no rule checks it.', 'assetmatch'),
                'solution' => __('Put it back in service, or check why it is still switched on.', 'assetmatch'),
                'severity' => self::MEDIUM,
                'objects'  => __('Computers, phones', 'assetmatch'),
                'fix'      => __('Put back in service', 'assetmatch'),
            ],
            // 0.11.0
            'agent_double' => [
                'label'    => __('Two inventory agents on the computer', 'assetmatch'),
                'reason'   => __('FusionInventory Agent and GLPI Agent are both installed. GLPI keeps one agent per form: each inventory of one removes the other, and the tasks of GLPI Inventory waiting for the removed one are cancelled.', 'assetmatch'),
                'solution' => __('Uninstall FusionInventory Agent and keep GLPI Agent (for instance with a package of GLPI Inventory sent through GLPI Agent).', 'assetmatch'),
                'severity' => self::MEDIUM,
                'objects'  => __('Computers', 'assetmatch'),
                'fix'      => '',
            ],
            'agent_no_deploy' => [
                'label'    => __('Agent without deployment', 'assetmatch'),
                'reason'   => __('The GLPI Agent of the computer says it has no deployment module: no package nor task of deployment of GLPI Inventory can reach it.', 'assetmatch'),
                'solution' => __('Install GLPI Agent again with its deployment module, then check in GLPI, after its next contact, that the agent has it.', 'assetmatch'),
                'severity' => self::MEDIUM,
                'objects'  => __('Computers', 'assetmatch'),
                'fix'      => '',
            ],
            'agent_name' => [
                'label'    => __('Agent named after another computer', 'assetmatch'),
                'reason'   => __('The name of the agent starts with another name than the one of the computer: the computer was renamed or given to someone else after the agent was installed, or it comes from a copied image.', 'assetmatch'),
                'solution' => __('Usually without effect. For a copied image, check that each computer has its own form; to rename the agent, install it again.', 'assetmatch'),
                'severity' => self::LOW,
                'objects'  => __('Computers', 'assetmatch'),
                'fix'      => '',
                'default_on' => false,
            ],
            'renew' => [
                'label'    => __('Computer to renew', 'assetmatch'),
                'reason'   => __('The computer is older than the age set, or has less memory than the minimum set: it slows its user down and costs more to keep.', 'assetmatch'),
                'solution' => __('Plan its replacement: the list by location helps to prepare the budget.', 'assetmatch'),
                'severity' => self::LOW,
                'objects'  => __('Computers', 'assetmatch'),
                'fix'      => '',
            ],
        ];
    }

    /** @return array{label: string, reason: string, solution: string, severity: int, objects: string, fix: string, delay?: bool}|null */
    public static function get(string $key): ?array
    {
        return self::all()[$key] ?? null;
    }

    /** @return array<int, string> */
    public static function severities(): array
    {
        return [
            self::LOW    => __('Low', 'assetmatch'),
            self::MEDIUM => __('Medium', 'assetmatch'),
            self::HIGH   => __('High', 'assetmatch'),
        ];
    }

    public static function severityColor(int $s): string
    {
        return match ($s) {
            self::HIGH   => 'red',
            self::MEDIUM => 'orange',
            default      => 'azure',
        };
    }
}
