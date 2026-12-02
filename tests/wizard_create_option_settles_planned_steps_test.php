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
use mod_booking\local\wizard\engine_component;
use mod_booking\local\wizard\options\skills\create_option_skill;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/booking/lib.php');

/**
 * A create command that carried the trainer and the places names the planned steps it already did.
 *
 * @package    mod_booking
 * @category   test
 * @copyright  2026 Wunderbyte GmbH <info@wunderbyte.at>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_booking\local\wizard\options\skills\create_option_skill
 */
final class wizard_create_option_settles_planned_steps_test extends booking_advanced_testcase {
    /**
     * The wordings the selector used for these steps in the full runs of 30.11. and 01.12.2026.
     *
     * @return array[] Per case: the pattern constant, the intent, whether it has to match.
     */
    public static function intent_provider(): array {
        // The skill class extends a class of the engine that is only known once the aliases are set.
        engine_component::ensure_engine_aliases();
        $trainer = create_option_skill::PLANNED_TRAINER_STEP;
        $capacity = create_option_skill::PLANNED_CAPACITY_STEP;
        return [
            [$trainer, 'update_option_trainer', true],
            [$trainer, 'mod_booking.update_option_trainer', true],
            [$trainer, 'assign trainer', true],
            [$trainer, 'assign the trainer', true],
            [$trainer, 'assign trainer to the option', true],
            [$trainer, 'assign trainer to the new option', true],
            [$trainer, 'assign the trainer to the booking option', true],
            [$trainer, 'assign trainer to all five options', false],
            [$trainer, 'assign trainer Anna Steiner to Yoga im Park', false],
            [$trainer, 'update booking option KI in Moodle 5', false],
            [$trainer, 'set capacity', false],
            [$trainer, '', false],
            [$capacity, 'set_capacity', true],
            [$capacity, 'mod_booking.set_capacity', true],
            [$capacity, 'mod_booking.set_option_capacity', true],
            [$capacity, 'configure_option_capacity', true],
            [$capacity, 'set capacity', true],
            [$capacity, 'set capacity to 10', true],
            [$capacity, 'set capacity for the option', true],
            [$capacity, 'configure_booking_instance', false],
            [$capacity, 'set capacity of all yoga options to 15', false],
            [$capacity, 'assign trainer', false],
            [$capacity, 'create option for Friday', false],
        ];
    }

    /**
     * The patterns match the bare steps only, never a step that names another target.
     *
     * @dataProvider intent_provider
     * @param string $pattern The pattern.
     * @param string $intent The intent of a planned step.
     * @param bool $expected Whether the pattern has to match.
     */
    public function test_patterns_match_the_bare_steps_only(string $pattern, string $intent, bool $expected): void {
        $this->assertSame($expected, preg_match($pattern, $intent) === 1, $intent);
    }

    /**
     * Which steps a command settles follows from the values it carried.
     */
    public function test_settled_steps_follow_the_values_of_the_command(): void {
        engine_component::ensure_engine_aliases();
        $trainer = create_option_skill::PLANNED_TRAINER_STEP;
        $capacity = create_option_skill::PLANNED_CAPACITY_STEP;

        $both = create_option_skill::planned_steps_settled_by(['text' => 'A', 'teacherquery' => 'steiner', 'maxanswers' => 10]);
        $this->assertSame([$trainer, $capacity], $both);
        $this->assertSame([$trainer], create_option_skill::planned_steps_settled_by(['text' => 'A', 'teacheremail' => 'a@b.at']));
        $this->assertSame([$trainer], create_option_skill::planned_steps_settled_by(['text' => 'A', 'teacherids' => [5]]));
        $this->assertSame([$capacity], create_option_skill::planned_steps_settled_by(['text' => 'A', 'maxanswers' => '20']));
        // Unlimited places and no trainer: the steps of the plan still have their work to do.
        $this->assertSame([], create_option_skill::planned_steps_settled_by(['text' => 'A', 'maxanswers' => 0]));
        $this->assertSame([], create_option_skill::planned_steps_settled_by(['text' => 'A', 'teacherquery' => ' ']));
        $this->assertSame([], create_option_skill::planned_steps_settled_by(['text' => 'A', 'teacherids' => []]));
    }

    /**
     * An executed create with places reports the capacity step as settled; one without reports nothing.
     */
    public function test_executed_create_names_the_settled_steps(): void {
        $this->resetAfterTest();
        engine_component::ensure_engine_aliases();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $booking = $this->getDataGenerator()->create_module('booking', [
            'course' => $course->id, 'name' => 'Settle Test', 'eventtype' => 'Webinar', 'bookingmanager' => 'admin',
        ]);
        $contextid = (int)context_module::instance((int)$booking->cmid)->id;
        $adminid = (int)get_admin()->id;
        $start = strtotime('next saturday 14:00') + WEEKSECS;
        $skill = new create_option_skill();

        $dto = $skill->preflight([
            'text' => 'Presentation with places',
            'coursestarttime' => $start,
            'courseendtime' => $start + HOURSECS,
            'maxanswers' => 10,
        ], $contextid, $adminid);
        $this->assertContains((string)$dto->status, ['pass', 'soft_block'], json_encode($dto->issues));
        $result = $skill->execute((array)$dto->preparedinput, $contextid, $adminid);
        $this->assertSame('executed', (string)($result['status'] ?? ''), (string)($result['detail'] ?? ''));
        $this->assertSame([create_option_skill::PLANNED_CAPACITY_STEP], $result['settles_planned_steps']);

        $dto = $skill->preflight([
            'text' => 'Presentation without places',
            'coursestarttime' => $start + DAYSECS,
            'courseendtime' => $start + DAYSECS + HOURSECS,
        ], $contextid, $adminid);
        $this->assertContains((string)$dto->status, ['pass', 'soft_block'], json_encode($dto->issues));
        $result = $skill->execute((array)$dto->preparedinput, $contextid, $adminid);
        $this->assertSame('executed', (string)($result['status'] ?? ''), (string)($result['detail'] ?? ''));
        $this->assertSame([], $result['settles_planned_steps']);
    }
}
