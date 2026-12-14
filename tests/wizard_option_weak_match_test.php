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
use context_module;
use mod_booking\local\wizard\booking\booking_skill_support;
use mod_booking\local\wizard\engine_component;
use mod_booking\local\wizard\options\skills\update_option_skill;
use mod_booking\local\wizard\options\skills\update_option_trainer_skill;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/booking/lib.php');

/**
 * A write does not act on an option that only one word of the request points at.
 *
 * Praxissuite row B6-d (Wunderbyte-GmbH/Wunderbyte-GmbH#2885; wrong in two or three of three conversations in every
 * run): after the duplicate question the user wrote "nein, die von gestern sollst du nehmen", the model sent the
 * option query "die von gestern", no title held that phrase, and the search by single words found "von" in the title
 * of one other option, "von Billy". That option got the new capacity and the new trainer, without a question.
 *
 * For the write skills such a hit is now a miss: the skill offers the options of the activity. It does not put that
 * option first (run t31: offered first, the model took it again in one of three conversations). A hit that two words
 * of the request stand behind, a phrase that a title holds and an exact title are taken as before, and so is every hit
 * of a reading skill.
 *
 * @package    mod_booking
 * @category   test
 * @copyright  2026 Wunderbyte GmbH <info@wunderbyte.at>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_booking\local\wizard\booking\booking_skill_support
 * @covers     \mod_booking\local\wizard\options\skills\update_option_skill
 * @covers     \mod_booking\local\wizard\options\skills\update_option_trainer_skill
 */
final class wizard_option_weak_match_test extends booking_advanced_testcase {
    /** @var int Course-module id of the test instance. */
    private int $cmid = 0;

    /** @var int Module context id of the test instance. */
    private int $contextid = 0;

    /** @var int[] Option ids by title. */
    private array $options = [];

    /**
     * Setup: a booking instance with four options.
     */
    protected function setUp(): void {
        parent::setUp();
        engine_component::ensure_engine_aliases();
        $this->resetAfterTest();
        $this->setAdminUser();
        global $PAGE;
        $course = $this->getDataGenerator()->create_course();
        $booking = $this->getDataGenerator()->create_module('booking', [
            'course' => $course->id, 'name' => 'Weak Match Test', 'eventtype' => 'Webinar', 'bookingmanager' => 'admin',
        ]);
        $this->cmid = (int)$booking->cmid;
        $this->contextid = (int)context_module::instance($this->cmid)->id;
        $PAGE->set_url('/mod/booking/view.php', ['id' => $this->cmid]);

        $gen = $this->getDataGenerator()->get_plugin_generator('mod_booking');
        foreach (['von Billy', 'Präsentation Agent', 'Pilates am Abend', 'Yoga Montag'] as $title) {
            $this->options[$title] = (int)$gen->create_option([
                'bookingid' => (int)$booking->id, 'text' => $title, 'maxanswers' => 20, 'type' => 0,
            ])->id;
        }
    }

    /**
     * Issues of a preflight result as arrays.
     *
     * @param object $dto
     * @return array[]
     */
    private function issues(object $dto): array {
        return json_decode(json_encode($dto->issues), true) ?: [];
    }

    /**
     * For a write, an option that one word of several points at is a choice to offer, not a hit.
     */
    public function test_one_word_of_several_is_no_hit_for_a_write(): void {
        $result = booking_skill_support::resolve_single_option($this->cmid, 'die von gestern', '', true);

        $this->assertSame('error', (string)$result['status'], json_encode($result));
        $this->assertSame('OPTION_WEAK_MATCH', (string)($result['issue_code'] ?? ''));
        $this->assertArrayNotHasKey('optionid', $result);
    }

    /**
     * A reading skill keeps the hit: a wrong answer can be seen and asked again, nothing is changed by it.
     */
    public function test_a_read_keeps_the_hit(): void {
        $result = booking_skill_support::resolve_single_option($this->cmid, 'die von gestern');

        $this->assertSame('ok', (string)$result['status'], json_encode($result));
        $this->assertSame($this->options['von Billy'], (int)$result['optionid']);
    }

    /**
     * What was certain stays certain for a write: two words of the request, a phrase of the title, the exact title.
     */
    public function test_stronger_hits_are_taken_as_before(): void {
        $twowords = booking_skill_support::resolve_single_option($this->cmid, 'Pilates heute Abend', '', true);
        $this->assertSame('ok', (string)$twowords['status'], json_encode($twowords));
        $this->assertSame($this->options['Pilates am Abend'], (int)$twowords['optionid']);

        $phrase = booking_skill_support::resolve_single_option($this->cmid, 'Pilates am', '', true);
        $this->assertSame('ok', (string)$phrase['status'], json_encode($phrase));
        $this->assertSame($this->options['Pilates am Abend'], (int)$phrase['optionid']);

        $exact = booking_skill_support::resolve_single_option($this->cmid, 'Yoga Montag', '', true);
        $this->assertSame('ok', (string)$exact['status'], json_encode($exact));
        $this->assertSame($this->options['Yoga Montag'], (int)$exact['optionid']);
    }

    /**
     * update_option does not prepare the change for that option; it offers the options of the activity.
     */
    public function test_update_option_offers_choices_instead_of_changing_the_option(): void {
        global $USER;
        $dto = (new update_option_skill())->preflight(
            ['optionquery' => 'die von gestern', 'maxanswers' => 10],
            $this->contextid,
            (int)$USER->id
        );

        $this->assertNotContains((string)$dto->status, ['pass', 'soft_block'], json_encode($dto->issues));
        $issue = $this->issues($dto)[0];
        $this->assertSame('OPTION_RESOLUTION_FAILED', (string)$issue['code']);
        $this->assertSame('optionid', (string)($issue['field'] ?? ''));
        $ids = array_map(static fn(array $candidate): int => (int)$candidate['id'], (array)$issue['candidates']);
        sort($ids);
        $expected = array_values($this->options);
        sort($expected);
        $this->assertSame($expected, $ids, json_encode($issue));
    }

    /**
     * The trainer skill does the same.
     */
    public function test_update_option_trainer_offers_choices_too(): void {
        global $USER;
        $dto = (new update_option_trainer_skill())->preflight(
            ['optionquery' => 'die von gestern', 'teacherids' => [(int)$USER->id]],
            $this->contextid,
            (int)$USER->id
        );

        $this->assertNotContains((string)$dto->status, ['pass', 'soft_block'], json_encode($dto->issues));
        $issue = $this->issues($dto)[0];
        $this->assertSame('OPTION_RESOLUTION_FAILED', (string)$issue['code']);
        $this->assertSame('optionid', (string)($issue['field'] ?? ''));
        $this->assertCount(4, (array)$issue['candidates'], json_encode($issue));
    }

    /**
     * A request with two words of the title still reaches its option in update_option.
     */
    public function test_update_option_still_takes_a_hit_of_two_words(): void {
        global $USER;
        $dto = (new update_option_skill())->preflight(
            ['optionquery' => 'Pilates heute Abend', 'maxanswers' => 10],
            $this->contextid,
            (int)$USER->id
        );

        $this->assertContains((string)$dto->status, ['pass', 'soft_block'], json_encode($dto->issues));
        $this->assertSame($this->options['Pilates am Abend'], (int)((array)$dto->preparedinput)['optionid']);
    }

    /**
     * An option whose location is "Europahalle", beside the four of the setup.
     *
     * @return int Option id.
     */
    private function option_in_the_europahalle(): int {
        global $DB;
        $bookingid = (int)$DB->get_field('course_modules', 'instance', ['id' => $this->cmid], MUST_EXIST);
        $gen = $this->getDataGenerator()->get_plugin_generator('mod_booking');
        $id = (int)$gen->create_option([
            'bookingid' => $bookingid, 'text' => 'Seminar on Violence', 'maxanswers' => 20, 'type' => 0,
            'location' => 'Europahalle',
        ])->id;
        // The location as the option search reads it, whatever the generator did with the field.
        $DB->set_field('booking_options', 'location', 'Europahalle', ['id' => $id]);
        singleton_service::destroy_instance();
        \cache_helper::purge_all();
        return $id;
    }

    /**
     * For a write, a hit that the title does not carry is no hit.
     *
     * Praxissuite row B1-d, thread 18332 and 19 stored cards: after "und die trainerin?", "bei allen" the model sent
     * the option query "alle". The option search also reads other fields and parts of words; the letters "alle" stand
     * in the location "Europahalle" of one option, the only hit among 189, and that option got the trainer.
     */
    public function test_a_hit_outside_the_title_is_no_hit_for_a_write(): void {
        $this->option_in_the_europahalle();

        foreach (['alle', 'halle', 'ropaha', 'Europahalle'] as $query) {
            $write = booking_skill_support::resolve_single_option($this->cmid, $query, '', true);
            $this->assertSame('error', (string)$write['status'], $query . ': ' . json_encode($write));
            $this->assertSame('OPTION_WEAK_MATCH', (string)($write['issue_code'] ?? ''), $query);
        }
    }

    /**
     * A reading skill keeps such a hit: looking an option up by its location harms nothing.
     */
    public function test_a_read_keeps_a_hit_outside_the_title(): void {
        $id = $this->option_in_the_europahalle();

        $read = booking_skill_support::resolve_single_option($this->cmid, 'Europahalle', '');
        $this->assertSame('ok', (string)$read['status'], json_encode($read));
        $this->assertSame($id, (int)$read['optionid']);
    }

    /**
     * A word of the title is firm ground for a write; a part of a title word is not.
     */
    public function test_a_word_of_the_title_is_a_hit_for_a_write_and_a_part_of_one_is_not(): void {
        $id = $this->option_in_the_europahalle();

        foreach (['Seminar', 'violence', 'Seminar on Violence', 'seminar violence'] as $query) {
            $write = booking_skill_support::resolve_single_option($this->cmid, $query, '', true);
            $this->assertSame('ok', (string)$write['status'], $query . ': ' . json_encode($write));
            $this->assertSame($id, (int)$write['optionid'], $query);
        }
        $write = booking_skill_support::resolve_single_option($this->cmid, 'Pilates', '', true);
        $this->assertSame($this->options['Pilates am Abend'], (int)($write['optionid'] ?? 0), json_encode($write));

        foreach (['Semin', 'iolen'] as $query) {
            $write = booking_skill_support::resolve_single_option($this->cmid, $query, '', true);
            $this->assertSame('error', (string)$write['status'], $query . ': ' . json_encode($write));
            $this->assertSame('OPTION_WEAK_MATCH', (string)($write['issue_code'] ?? ''), $query);
            // A read takes the part of a word as before.
            $read = booking_skill_support::resolve_single_option($this->cmid, $query, '');
            $this->assertSame('ok', (string)$read['status'], $query . ': ' . json_encode($read));
        }
    }

    /**
     * The trainer skill prepares no change for the option the word hit; it offers the options of the activity.
     */
    public function test_update_option_trainer_offers_choices_for_a_hit_outside_the_title(): void {
        global $USER;
        $id = $this->option_in_the_europahalle();

        $dto = (new update_option_trainer_skill())->preflight(
            ['optionquery' => 'alle', 'teacherids' => [(int)$USER->id]],
            $this->contextid,
            (int)$USER->id
        );

        $this->assertNotContains((string)$dto->status, ['pass', 'soft_block'], json_encode($dto->issues));
        $issue = $this->issues($dto)[0];
        $this->assertSame('OPTION_RESOLUTION_FAILED', (string)$issue['code']);
        $this->assertSame('optionid', (string)($issue['field'] ?? ''));
        $ids = array_map(static fn(array $candidate): int => (int)$candidate['id'], (array)$issue['candidates']);
        $this->assertCount(5, $ids, json_encode($issue));
        $this->assertContains($id, $ids);
    }

    /**
     * update_option does the same for a change of the option itself.
     */
    public function test_update_option_offers_choices_for_a_hit_outside_the_title(): void {
        global $USER;
        $this->option_in_the_europahalle();

        $dto = (new update_option_skill())->preflight(
            ['optionquery' => 'alle', 'maxanswers' => 10],
            $this->contextid,
            (int)$USER->id
        );

        $this->assertNotContains((string)$dto->status, ['pass', 'soft_block'], json_encode($dto->issues));
        $this->assertSame('OPTION_RESOLUTION_FAILED', (string)$this->issues($dto)[0]['code']);
    }
}
