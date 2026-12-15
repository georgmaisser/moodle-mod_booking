<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace mod_booking;

use advanced_testcase;
use mod_booking\local\wizard\options\skills\bulk_update_options_skill;
use mod_booking\local\wizard\options\skills\update_option_trainer_skill;

/**
 * The trainer skill's card is about ONE option and sends a trainer for several options to the bulk skill.
 *
 * The selector follows the cards. The card of update_option_trainer said "Trainers of an option" and named no
 * sibling for several options, and the card of bulk_update_options does not speak of trainers. After the bulk skill's
 * question "for the 5 options of this conversation or for all 194?" the reply "die fünf neuen" went to
 * update_option_trainer, which looked for an option of that name (Praxissuite row B1-d, thread 18484 of 15.12.2026).
 * Replay of 48 stored selector prompts of that turn: the bulk skill selected in 24 with the old lines, in 41 with the
 * trainer card's lines below; 107 control calls of other turns kept their skill, one misrouted request found its skill.
 * The wording is the measured one: change it only with a new replay (docs repo, tools/praxis/checks_1127/run1215).
 *
 * @package    mod_booking
 * @category   test
 * @copyright  2026 Wunderbyte GmbH <info@wunderbyte.at>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_booking\local\wizard\options\skills\update_option_trainer_skill
 * @covers     \mod_booking\local\wizard\options\skills\bulk_update_options_skill
 */
final class wizard_trainer_card_one_option_test extends advanced_testcase {
    use \mod_booking\tests\agent_extension_test_trait;

    /**
     * The skills need the engine.
     */
    protected function setUp(): void {
        $this->skip_without_agent_extension();
        parent::setUp();
        \mod_booking\local\wizard\engine_component::ensure_engine_aliases();
        $this->resetAfterTest(true);
    }

    /**
     * The trainer card: one option, and several options are the bulk skill's.
     */
    public function test_the_trainer_card_is_about_one_option(): void {
        $schema = (new update_option_trainer_skill())->get_schema();

        $this->assertSame('Trainers of ONE option.', (string)$schema['is']);
        $this->assertSame(
            'Participants booked into the option (book_users); the same trainer for several options at once '
                . '(bulk_update_options).',
            (string)$schema['not']
        );
    }

    /**
     * The bulk card names the trainer skill back: a fence between two cards is mutual.
     */
    public function test_the_bulk_card_names_the_trainer_skill_back(): void {
        $schema = (new bulk_update_options_skill())->get_schema();

        $this->assertSame('Many options in one call.', (string)$schema['is']);
        $this->assertSame(
            'One single option (update_option); the trainer of one single option (update_option_trainer).',
            (string)$schema['not']
        );
    }
}
