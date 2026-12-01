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

use mod_booking\tests\booking_advanced_testcase;
use mod_booking\local\wizard\engine_component;
use mod_booking\local\wizard\options\skills\option_preview_builder;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/booking/lib.php');

/**
 * A card that sets trainers names the trainers its target options have now: they are replaced.
 *
 * Wunderbyte-GmbH/Wunderbyte-GmbH#2886 (Praxissuite row B1-d, thread 12218): "bei allen" set a trainer on every option of
 * the activity and replaced the trainers they had; the card showed the new trainer only. Row B6-d of run t28: the
 * trainer of the option "von Billy" was replaced by a card that said nothing of a trainer it had.
 *
 * @package    mod_booking
 * @category   test
 * @copyright  2026 Wunderbyte GmbH <info@wunderbyte.at>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_booking\local\wizard\options\skills\option_preview_builder
 */
final class wizard_option_card_replaced_trainers_test extends booking_advanced_testcase {
    /** @var int[] Option ids: "lena" has one trainer, "ben" has another, "none" has no trainer. */
    private array $options = [];

    /** @var \stdClass[] The two trainers by key. */
    private array $trainers = [];

    /**
     * Setup: a booking instance with three options, two of them with a trainer.
     */
    protected function setUp(): void {
        parent::setUp();
        engine_component::ensure_engine_aliases();
        $this->resetAfterTest();
        $this->setAdminUser();
        global $DB;

        $course = $this->getDataGenerator()->create_course();
        $this->trainers['lena'] = $this->getDataGenerator()->create_user(['firstname' => 'Lena', 'lastname' => 'Lehrer']);
        $this->trainers['ben'] = $this->getDataGenerator()->create_user(['firstname' => 'Ben', 'lastname' => 'Berater']);
        foreach ($this->trainers as $trainer) {
            $this->getDataGenerator()->enrol_user($trainer->id, $course->id, 'editingteacher');
        }
        $booking = $this->getDataGenerator()->create_module('booking', [
            'course' => $course->id, 'name' => 'Trainer Test', 'eventtype' => 'Webinar', 'bookingmanager' => 'admin',
        ]);
        $gen = $this->getDataGenerator()->get_plugin_generator('mod_booking');
        foreach (['lena' => 'Yoga Montag', 'ben' => 'Yoga Mittwoch', 'none' => 'Nähcafé'] as $key => $title) {
            $record = ['bookingid' => (int)$booking->id, 'text' => $title, 'maxanswers' => 10, 'type' => 0];
            if (isset($this->trainers[$key])) {
                $record['teachersforoption'] = $this->trainers[$key]->username;
            }
            $this->options[$key] = (int)$gen->create_option($record)->id;
        }
        $this->assertSame(1, $DB->count_records('booking_teachers', ['optionid' => $this->options['lena']]));
        $this->assertSame(0, $DB->count_records('booking_teachers', ['optionid' => $this->options['none']]));
    }

    /**
     * The value of the row on the trainers an option has now, null when the card has no such row.
     *
     * @param array|null $descriptor
     * @return string|null
     */
    private function current_trainers_row(?array $descriptor): ?string {
        $label = get_string('previewlabel_currentteachers', 'booking');
        foreach ((array)($descriptor['rows'] ?? []) as $row) {
            if ((string)($row['label'] ?? '') === $label) {
                return (string)$row['value'];
            }
        }
        return null;
    }

    /**
     * One option: the card names the trainer who is replaced.
     */
    public function test_the_trainer_card_names_the_replaced_trainer(): void {
        $card = option_preview_builder::trainer_descriptor(['optionid' => $this->options['lena'], 'teacherquery' => 'Max Neu']);

        $this->assertSame(
            get_string('previewvalue_teachersreplaced', 'booking', fullname($this->trainers['lena'])),
            $this->current_trainers_row($card)
        );
    }

    /**
     * The same on the card of update_option when it sets a trainer, and nothing when it sets none.
     */
    public function test_the_update_card_names_the_replaced_trainer_only_with_a_trainer_change(): void {
        $withtrainer = option_preview_builder::update_descriptor([
            'optionid' => $this->options['ben'], 'teacherquery' => 'Max Neu', 'maxanswers' => 12,
        ]);
        $this->assertSame(
            get_string('previewvalue_teachersreplaced', 'booking', fullname($this->trainers['ben'])),
            $this->current_trainers_row($withtrainer)
        );

        $seatsonly = option_preview_builder::update_descriptor(['optionid' => $this->options['ben'], 'maxanswers' => 12]);
        $this->assertNull($this->current_trainers_row($seatsonly));
    }

    /**
     * Nothing is replaced where the option has no trainer or the command names the trainer it has.
     */
    public function test_no_row_where_nothing_is_replaced(): void {
        $none = option_preview_builder::trainer_descriptor(['optionid' => $this->options['none'], 'teacherquery' => 'Max Neu']);
        $this->assertNull($this->current_trainers_row($none));

        $sameid = option_preview_builder::trainer_descriptor([
            'optionid' => $this->options['lena'], 'teacherids' => [(int)$this->trainers['lena']->id],
        ]);
        $this->assertNull($this->current_trainers_row($sameid));

        $samename = option_preview_builder::trainer_descriptor([
            'optionid' => $this->options['lena'], 'teacherquery' => fullname($this->trainers['lena']),
        ]);
        $this->assertNull($this->current_trainers_row($samename));

        $sameemail = option_preview_builder::trainer_descriptor([
            'optionid' => $this->options['lena'], 'teacheremail' => $this->trainers['lena']->email,
        ]);
        $this->assertNull($this->current_trainers_row($sameemail));
    }

    /**
     * Several options: the card says on how many of them trainers are replaced.
     */
    public function test_the_bulk_card_counts_the_options_with_trainers(): void {
        $card = option_preview_builder::bulk_descriptor([
            'optionids' => array_values($this->options), 'teacherquery' => 'Max Neu',
        ]);

        $this->assertSame(
            get_string('previewvalue_teachersreplacedcount', 'booking', (object)['count' => 2, 'total' => 3]),
            $this->current_trainers_row($card)
        );
    }

    /**
     * The new strings exist in German and in English.
     */
    public function test_the_strings_exist_in_both_languages(): void {
        global $CFG;
        $keys = ['previewlabel_currentteachers', 'previewvalue_teachersreplaced', 'previewvalue_teachersreplacedcount'];
        // Read from the files: the test site has no German language pack, the string manager would answer in English.
        $texts = [];
        foreach (['en', 'de'] as $lang) {
            $string = [];
            include($CFG->dirroot . '/mod/booking/lang/' . $lang . '/booking.php');
            foreach ($keys as $key) {
                $this->assertArrayHasKey($key, $string, $lang);
            }
            $texts[$lang] = array_intersect_key($string, array_flip($keys));
        }
        foreach ($keys as $key) {
            $this->assertNotSame($texts['en'][$key], $texts['de'][$key], $key);
        }
    }
}
