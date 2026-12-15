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
use context_module;
use mod_booking\local\wizard\booking\booking_skill_support;
use mod_booking\local\wizard\options\skills\get_option_details_skill;
use mod_booking\local\wizard\options\skills\update_option_skill;
use mod_booking\local\wizard\options\skills\update_option_trainer_skill;
use mod_booking_generator;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/booking/lib.php');

/**
 * After a miss the offered list leads with the options this conversation created.
 *
 * Praxissuite row B1-d (Wunderbyte-GmbH/Wunderbyte-GmbH#2886, runs t79 and t81 of 14.12.2026): five options were
 * created in the conversation, the next messages said "bei allen" and "die fünf neuen". No title carries those words,
 * so the skill offered the options of the activity: 50 of 194, led by the ones that start next, none of them the five
 * of the conversation. The person could not pick what they meant. The options the conversation created now lead that
 * list. The order comes from the state of the conversation alone, never from the wording of the request.
 *
 * @package    mod_booking
 * @category   test
 * @copyright  2026 Wunderbyte GmbH <info@wunderbyte.at>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_booking\local\wizard\options\skills\booking_skill_base
 * @covers     \mod_booking\local\wizard\options\skills\update_option_trainer_skill
 * @covers     \mod_booking\local\wizard\options\skills\update_option_skill
 * @covers     \mod_booking\local\wizard\options\skills\get_option_details_skill
 */
final class wizard_option_miss_conversation_first_test extends advanced_testcase {
    use \mod_booking\tests\agent_extension_test_trait;

    /** @var int Course-module id. */
    private int $cmid = 0;

    /** @var int Booking instance id. */
    private int $bookingid = 0;

    /** @var int Module context id. */
    private int $contextid = 0;

    /**
     * One booking activity.
     */
    protected function setUp(): void {
        $this->skip_without_agent_extension();
        parent::setUp();
        \mod_booking\local\wizard\engine_component::ensure_engine_aliases();
        $this->resetAfterTest(true);
        $this->setAdminUser();
        singleton_service::destroy_instance();
        global $PAGE;
        $course = $this->getDataGenerator()->create_course();
        $booking = $this->getDataGenerator()->create_module('booking', ['course' => $course->id, 'name' => 'Own first']);
        $this->cmid = (int)$booking->cmid;
        $this->bookingid = (int)$booking->id;
        $this->contextid = (int)context_module::instance($this->cmid)->id;
        $PAGE->set_url('/mod/booking/view.php', ['id' => $this->cmid]);
    }

    /**
     * Create an option with one session.
     *
     * @param string $title
     * @param int $start
     * @return int
     */
    private function option(string $title, int $start): int {
        /** @var mod_booking_generator $generator */
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_booking');
        $id = (int)$generator->create_option((object)[
            'bookingid' => $this->bookingid,
            'text' => $title,
            'importing' => 1,
            'optiondateid_0' => 0,
            'coursestarttime_0' => $start,
            'courseendtime_0' => $start + HOURSECS,
        ])->id;
        singleton_service::destroy_instance();
        return $id;
    }

    /**
     * Let the admin's conversation in this booking activity have created these options: an executed step of the
     * thread declared them, as the engine's ledger stores it. Skips where the engine in use does not keep that.
     *
     * @param int[] $optionids
     * @return void
     */
    private function declare_created(array $optionids): void {
        global $USER;
        $ledgerclass = '\\bookingextension_agent\\local\\wizard\\services\\execution_observation_ledger';
        $storeclass = '\\bookingextension_agent\\local\\wizard\\conversation_store';
        if (!class_exists($ledgerclass) || !defined($ledgerclass . '::RESULT_TOUCHED_OBJECTS')) {
            $this->markTestSkipped('The engine in use does not keep what a step touched.');
        }
        $store = new $storeclass();
        $threadid = (int)$store->get_or_create_thread((int)$USER->id, $this->contextid)->id;
        (new $ledgerclass($store))->append_from_results($threadid, [
            ['skill' => 'mod_booking.create_option', 'status' => 'executed', 'observation_full' => 'Options created.'],
        ], ['run_id' => 1, $ledgerclass::RESULT_TOUCHED_OBJECTS => [
            0 => ['groups' => [[
                'type' => booking_skill_support::TOUCHED_OPTION_TYPE,
                'action' => 'created',
                'ids' => $optionids,
            ]], 'complete' => true],
        ]]);
    }

    /**
     * The skills that share the question after a miss, each with an input that names the option by query.
     *
     * @param string $query
     * @return array<string,array{0:object,1:array}>
     */
    private function skills(string $query): array {
        return [
            'update_option_trainer' => [new update_option_trainer_skill(), ['optionquery' => $query, 'teacherids' => [2]]],
            'update_option' => [new update_option_skill(), ['optionquery' => $query, 'location' => 'Somewhere']],
            'get_option_details' => [new get_option_details_skill(), ['optionquery' => $query]],
        ];
    }

    /**
     * The ids of the offered options, in the order of the list.
     *
     * @param object $skill
     * @param array $input
     * @param string $name
     * @return int[]
     */
    private function offered(object $skill, array $input, string $name): array {
        global $USER;
        $preflight = $skill->preflight($input, $this->contextid, (int)$USER->id);
        $this->assertNotSame('pass', $preflight->status, $name);
        foreach ($preflight->issues as $issue) {
            if (is_array($issue) && !empty($issue['candidates'])) {
                return array_map(static fn(array $c): int => (int)$c['id'], $issue['candidates']);
            }
        }
        $this->fail("$name: no issue with choices: " . json_encode($preflight->to_array()));
    }

    /**
     * Two options that start soon and were there before, three the conversation created for later days.
     *
     * @return array{0:int[],1:int[]} [the earlier options, the options of the conversation]
     */
    private function activity_with_a_conversation(): array {
        $earlier = [
            $this->option('Rooftop Yoga', strtotime('+2 days 18:00')),
            $this->option('Pilates am Abend', strtotime('+3 days 18:00')),
        ];
        $own = [
            $this->option('Kochkurs 1', strtotime('+10 days 10:00')),
            $this->option('Kochkurs 2', strtotime('+11 days 10:00')),
            $this->option('Kochkurs 3', strtotime('+12 days 10:00')),
        ];
        return [$earlier, $own];
    }

    /**
     * A miss: the options of the conversation lead the list, the others follow.
     */
    public function test_a_miss_offers_the_options_of_the_conversation_first(): void {
        [$earlier, $own] = $this->activity_with_a_conversation();
        $this->declare_created($own);

        foreach ($this->skills('the fresh ones') as $name => [$skill, $input]) {
            $ids = $this->offered($skill, $input, $name);

            $this->assertSame($own, array_slice($ids, 0, 3), "$name: the conversation's options lead");
            $this->assertEqualsCanonicalizing($earlier, array_slice($ids, 3), "$name: the others follow");
        }
    }

    /**
     * Without options of its own the conversation changes nothing: the next options lead, as before.
     */
    public function test_without_own_options_the_next_options_lead(): void {
        [$earlier, $own] = $this->activity_with_a_conversation();

        foreach ($this->skills('the fresh ones') as $name => [$skill, $input]) {
            $ids = $this->offered($skill, $input, $name);

            $this->assertSame($earlier, array_slice($ids, 0, 2), "$name: by start");
            $this->assertSame($own, array_slice($ids, 2), "$name: by start");
        }
    }

    /**
     * Several hits stay first, also when the conversation created other options.
     */
    public function test_several_hits_stay_first(): void {
        [$earlier, $own] = $this->activity_with_a_conversation();
        $hits = [
            $this->option('Tanzabend Salsa', strtotime('+20 days 19:00')),
            $this->option('Tanzabend Tango', strtotime('+21 days 19:00')),
        ];
        $this->declare_created($own);

        foreach ($this->skills('Tanzabend') as $name => [$skill, $input]) {
            $ids = $this->offered($skill, $input, $name);

            $this->assertEqualsCanonicalizing($hits, array_slice($ids, 0, 2), "$name: the matching options lead");
        }
    }
}
