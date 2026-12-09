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
use mod_booking\local\wizard\booking\booking_skill_support;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/booking/lib.php');

/**
 * Two persons named with "und" in one query are two persons.
 *
 * "Buche Nele Ried und Mats Berg in Präsentation Agent": the constructor passed the persons as the user wrote
 * them, in one query, and the skill answered that no user matches "Nele Ried und Mats Berg" (Praxissuite P1-2,
 * run t64, thread 17501; the conversation then went in a circle and nobody was booked).
 *
 * @package    mod_booking
 * @category   test
 * @copyright  2026 Wunderbyte GmbH <info@wunderbyte.at>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_booking\local\wizard\booking\booking_skill_support::resolve_users_for_booking
 * @covers     \mod_booking\local\wizard\booking\booking_skill_support::resolve_users_for_restriction
 */
final class wizard_user_query_several_names_test extends advanced_testcase {
    use \mod_booking\tests\agent_extension_test_trait;

    /**
     * Skip the entire case when the optional bookingextension_agent subplugin is absent.
     */
    public function setUp(): void {
        parent::setUp();
        $this->skip_without_agent_extension();
    }

    /**
     * The ways two persons are named in one sentence.
     *
     * @return array[]
     */
    public static function two_persons_provider(): array {
        return [
            'und, as in the conversation' => ['Nele Ried  und Mats Berg'],
            'and' => ['Nele Ried and Mats Berg'],
            'sowie' => ['Nele Ried sowie Mats Berg'],
            'ampersand' => ['Nele Ried & Mats Berg'],
            'semicolon' => ['Nele Ried; Mats Berg'],
            'comma, as before' => ['Nele Ried, Mats Berg'],
        ];
    }

    /**
     * Both persons are found, for a booking and for a restriction.
     *
     * @dataProvider two_persons_provider
     * @param string $query
     */
    public function test_two_persons_in_one_query_are_both_found(string $query): void {
        $this->resetAfterTest();
        $nele = $this->getDataGenerator()->create_user(['firstname' => 'Nele', 'lastname' => 'Ried']);
        $mats = $this->getDataGenerator()->create_user(['firstname' => 'Mats', 'lastname' => 'Berg']);
        $this->getDataGenerator()->create_user(['firstname' => 'Sophie', 'lastname' => 'Wagner']);

        $booking = booking_skill_support::resolve_users_for_booking($query);
        $this->assertSame([], $booking['errors'], $query);
        $this->assertEqualsCanonicalizing([(int)$nele->id, (int)$mats->id], $booking['userids'], $query);

        $restriction = booking_skill_support::resolve_users_for_restriction($query);
        $this->assertSame([], $restriction['errors'], $query);
        $this->assertEqualsCanonicalizing([(int)$nele->id, (int)$mats->id], $restriction['userids'], $query);
    }

    /**
     * Three persons, the last one joined with "und".
     */
    public function test_a_list_that_ends_with_und(): void {
        $this->resetAfterTest();
        $nele = $this->getDataGenerator()->create_user(['firstname' => 'Nele', 'lastname' => 'Ried']);
        $mats = $this->getDataGenerator()->create_user(['firstname' => 'Mats', 'lastname' => 'Berg']);
        $sophie = $this->getDataGenerator()->create_user(['firstname' => 'Sophie', 'lastname' => 'Wagner']);

        $booking = booking_skill_support::resolve_users_for_booking('Nele Ried, Mats Berg und Sophie Wagner');
        $this->assertSame([], $booking['errors']);
        $this->assertEqualsCanonicalizing([(int)$nele->id, (int)$mats->id, (int)$sophie->id], $booking['userids']);
    }

    /**
     * A person whose own name holds the word stays one person.
     */
    public function test_a_name_that_holds_the_word_is_not_split(): void {
        $this->resetAfterTest();
        $firm = $this->getDataGenerator()->create_user(['firstname' => 'Empfang', 'lastname' => 'Müller und Söhne']);
        $this->getDataGenerator()->create_user(['firstname' => 'Edmund', 'lastname' => 'Sand']);

        $booking = booking_skill_support::resolve_users_for_booking('Empfang Müller und Söhne');
        $this->assertSame([], $booking['errors']);
        $this->assertSame([(int)$firm->id], $booking['userids']);

        // The letters "und" inside a word join nothing.
        $edmund = booking_skill_support::resolve_users_for_booking('Edmund Sand');
        $this->assertSame([], $edmund['errors']);
        $this->assertCount(1, $edmund['userids']);
    }

    /**
     * One of two is unknown: the answer names that one, not the whole sentence; nobody is known: as before.
     */
    public function test_the_unknown_one_is_named(): void {
        $this->resetAfterTest();
        $nele = $this->getDataGenerator()->create_user(['firstname' => 'Nele', 'lastname' => 'Ried']);

        $booking = booking_skill_support::resolve_users_for_booking('Nele Ried und Zacharias Unbekannt');
        $this->assertSame([(int)$nele->id], $booking['userids']);
        $this->assertCount(1, $booking['errors']);
        $this->assertStringContainsString('Zacharias Unbekannt', $booking['errors'][0]);
        $this->assertStringNotContainsString('Nele Ried', $booking['errors'][0]);

        $nobody = booking_skill_support::resolve_users_for_booking('Zacharias Unbekannt und Xaver Niemand');
        $this->assertSame([], $nobody['userids']);
        $this->assertCount(1, $nobody['errors']);
        $this->assertStringContainsString('Zacharias Unbekannt und Xaver Niemand', $nobody['errors'][0]);
    }
}
