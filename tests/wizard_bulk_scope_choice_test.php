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
use mod_booking\local\wizard\options\skills\bulk_update_options_skill;
use mod_booking\local\wizard\options\skills\create_option_skill;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/booking/lib.php');

/**
 * "All" in a conversation that created options itself asks which options are meant.
 *
 * Praxissuite row B1-d (Wunderbyte-GmbH/Wunderbyte-GmbH#2886, thread 12218): four options were created in the
 * conversation, the next message said "bei allen", and the bulk update changed all 193 options of the activity. A
 * created option is now declared in the skill's result, the engine keeps it in the thread's ledger, and
 * bulk_update_options looks it up: when apply_to_all covers more than the conversation's own options, the skill
 * offers the two scopes as values of one field. The condition is state alone, never the wording of the request.
 *
 * @package    mod_booking
 * @category   test
 * @copyright  2026 Wunderbyte GmbH <info@wunderbyte.at>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_booking\local\wizard\options\skills\bulk_update_options_skill
 * @covers     \mod_booking\local\wizard\options\skills\create_option_skill
 * @covers     \mod_booking\local\wizard\booking\booking_skill_support
 */
final class wizard_bulk_scope_choice_test extends booking_advanced_testcase {
    /** @var int Course-module id of the test instance. */
    private int $cmid = 0;

    /** @var int Module context id of the test instance. */
    private int $contextid = 0;

    /** @var int[] The ids of the four options of the instance, in the order they were created. */
    private array $optionids = [];

    protected function setUp(): void {
        parent::setUp();
        engine_component::ensure_engine_aliases();
        $this->resetAfterTest();
        $this->setAdminUser();

        global $PAGE;
        $course = $this->getDataGenerator()->create_course();
        $booking = $this->getDataGenerator()->create_module('booking', [
            'course' => $course->id, 'name' => 'Scope Test', 'eventtype' => 'Webinar', 'bookingmanager' => 'admin',
        ]);
        $this->cmid = (int)$booking->cmid;
        $this->contextid = (int)context_module::instance($this->cmid)->id;
        $PAGE->set_url('/mod/booking/view.php', ['id' => $this->cmid]);

        $gen = $this->getDataGenerator()->get_plugin_generator('mod_booking');
        foreach (['Yoga Montag', 'Yoga Mittwoch', 'Töpfern am Abend', 'Nähcafé'] as $title) {
            $this->optionids[] = (int)$gen->create_option([
                'bookingid' => (int)$booking->id, 'text' => $title, 'maxanswers' => 10, 'type' => 0,
            ])->id;
        }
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
     * Preflight of a bulk update of the seats for "all".
     *
     * @param array $extra
     * @return \stdClass
     */
    private function preflight_all(array $extra = []) {
        global $USER;
        return (new bulk_update_options_skill())->preflight(
            ['apply_to_all' => true, 'maxanswers' => 18, 'cmid' => $this->cmid, 'outputlang' => 'en'] + $extra,
            $this->contextid,
            (int)$USER->id
        );
    }

    /**
     * Two of the four options are the conversation's own: "all" gets the choice between the two scopes.
     */
    public function test_all_after_own_creations_gets_the_choice(): void {
        $this->declare_created([$this->optionids[0], $this->optionids[1]]);

        $dto = $this->preflight_all();

        $this->assertNotContains((string)$dto->status, ['pass', 'soft_block'], 'no card before the scope is known');
        $issues = json_decode(json_encode($dto->issues), true);
        $this->assertSame('BULK_SCOPE_CHOICE_REQUIRED', $issues[0]['code'] ?? null, json_encode($issues));
        $this->assertSame('needs_clarification', $issues[0]['severity']);
        $this->assertSame('scope', $issues[0]['field']);
        $this->assertSame(['conversation', 'all'], array_column($issues[0]['candidates'], 'id'));
        $this->assertStringContainsString('2', (string)$issues[0]['candidates'][0]['label']);
        $this->assertStringContainsString('4', (string)$issues[0]['candidates'][1]['label']);
    }

    /**
     * The scope "conversation" narrows the command to the conversation's own options, and the card says so.
     */
    public function test_scope_conversation_takes_the_own_options(): void {
        $own = [$this->optionids[0], $this->optionids[1]];
        $this->declare_created($own);

        $dto = $this->preflight_all(['scope' => 'conversation']);

        $this->assertContains((string)$dto->status, ['pass', 'soft_block'], json_encode($dto->issues));
        $prepared = (array)$dto->preparedinput;
        $ids = array_map('intval', (array)$prepared['optionids']);
        sort($ids);
        $this->assertSame($own, $ids);
        $this->assertArrayNotHasKey('apply_to_all', $prepared, 'the command no longer says "all"');
        $this->assertArrayNotHasKey('scope', $prepared);
        $flat = json_encode((new bulk_update_options_skill())->describe_proposed_action($prepared), JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('Yoga Montag', $flat);
        $this->assertStringNotContainsString('Nähcafé', $flat);
    }

    /**
     * The scope "all" keeps every option.
     */
    public function test_scope_all_keeps_every_option(): void {
        $this->declare_created([$this->optionids[0], $this->optionids[1]]);

        $dto = $this->preflight_all(['scope' => 'all']);

        $this->assertContains((string)$dto->status, ['pass', 'soft_block'], json_encode($dto->issues));
        $prepared = (array)$dto->preparedinput;
        $this->assertCount(4, (array)$prepared['optionids']);
        $this->assertNotEmpty($prepared['apply_to_all']);
        $this->assertArrayNotHasKey('scope', $prepared);
    }

    /**
     * No question where it would have one answer only: the conversation created nothing here, or created every
     * option of the activity, or the command names a query.
     */
    public function test_no_choice_where_there_is_nothing_to_choose(): void {
        global $USER;
        $nothing = $this->preflight_all();
        $this->assertContains((string)$nothing->status, ['pass', 'soft_block'], json_encode($nothing->issues));
        $this->assertCount(4, (array)$nothing->preparedinput['optionids']);

        $this->declare_created($this->optionids);
        $everything = $this->preflight_all();
        $this->assertContains((string)$everything->status, ['pass', 'soft_block'], json_encode($everything->issues));
        $this->assertCount(4, (array)$everything->preparedinput['optionids']);

        $query = (new bulk_update_options_skill())->preflight(
            ['optionquery' => 'Yoga', 'maxanswers' => 18, 'cmid' => $this->cmid],
            $this->contextid,
            (int)$USER->id
        );
        $this->assertContains((string)$query->status, ['pass', 'soft_block'], json_encode($query->issues));
        $this->assertCount(2, (array)$query->preparedinput['optionids']);
    }

    /**
     * Only two of the three declared options are in this activity: an option of another activity or one that is
     * gone does not count as the conversation's work here.
     */
    public function test_only_options_of_this_activity_count(): void {
        global $USER;
        $this->declare_created([$this->optionids[0], $this->optionids[1], 999999]);

        $this->assertSame(
            [$this->optionids[0], $this->optionids[1]],
            booking_skill_support::option_ids_created_in_conversation($this->cmid, (int)$USER->id)
        );
    }

    /**
     * A created option is declared in the result of create_option.
     */
    public function test_create_option_declares_what_it_created(): void {
        global $USER;
        $skill = new create_option_skill();
        $start = strtotime('next saturday 10:00', time() + WEEKSECS);
        $dto = $skill->preflight([
            'text' => 'Yoga am Samstag',
            'coursestarttime' => $start,
            'courseendtime' => $start + (2 * HOURSECS),
            'maxanswers' => 12,
        ], $this->contextid, (int)$USER->id);
        $this->assertContains((string)$dto->status, ['pass', 'soft_block'], json_encode($dto->issues));

        $result = $skill->execute((array)$dto->preparedinput, $this->contextid, (int)$USER->id);

        $this->assertSame('executed', (string)($result['status'] ?? ''), (string)($result['detail'] ?? ''));
        $this->assertSame(
            [['type' => 'mod_booking:option', 'action' => 'created', 'ids' => [(int)$result['resultid']]]],
            $result['touched_objects'] ?? null
        );
    }
}
