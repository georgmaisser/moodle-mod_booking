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

/**
 * An option is found by the words of its title, in any order and with other words between them.
 *
 * People name an option in their own words ("ki aufbaukurs" for "KI im Unterricht Aufbaukurs (Baseline)"). The
 * phrase as a whole is no part of the title then. Inside a booking activity the option search matches the words one
 * by one already; the search over the whole site, which finds the activity of an option, did not. There an option
 * counts whose title holds every word of the request as a whole word.
 *
 * @package mod_booking
 * @category test
 * @copyright 2026 Wunderbyte GmbH <info@wunderbyte.at>
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \mod_booking\local\wizard\booking\booking_skill_support
 */
final class wizard_option_all_words_test extends advanced_testcase {
    use \mod_booking\tests\agent_extension_test_trait;

    /** @var int The activity with the courses on AI. */
    private int $cmid = 0;

    /** @var int A second activity in another course. */
    private int $othercmid = 0;

    /** @var array<string,int> option ids by title */
    private array $options = [];

    public function setUp(): void {
        parent::setUp();
        $this->skip_without_agent_extension();
        $this->resetAfterTest();
        singleton_service::destroy_instance();
        \cache_helper::purge_all();
        $this->setAdminUser();
        /** @var \mod_booking_generator $gen */
        $gen = self::getDataGenerator()->get_plugin_generator('mod_booking');

        $course = $this->getDataGenerator()->create_course();
        $booking = $this->getDataGenerator()->create_module('booking', ['course' => $course->id, 'name' => 'Training']);
        $titles = [
            'KI im Unterricht Aufbaukurs (Baseline)',
            'KI im Unterricht Grundlagen (Baseline)',
            'Yoga im Park',
            'Kino am Abend',
        ];
        foreach ($titles as $title) {
            $option = $gen->create_option((object) [
                'bookingid' => $booking->id,
                'courseid' => $course->id,
                'text' => $title,
                'description' => $title,
                'chooseorcreatecourse' => 0,
            ]);
            $this->options[$title] = (int)$option->id;
        }
        $this->cmid = (int)$booking->cmid;
        context_module::instance($this->cmid);

        $othercourse = $this->getDataGenerator()->create_course();
        $other = $this->getDataGenerator()->create_module('booking', ['course' => $othercourse->id, 'name' => 'Sport']);
        $option = $gen->create_option((object) [
            'bookingid' => $other->id,
            'courseid' => $othercourse->id,
            'text' => 'Pilates am Abend',
            'description' => 'Pilates am Abend',
            'chooseorcreatecourse' => 0,
        ]);
        $this->options['Pilates am Abend'] = (int)$option->id;
        $this->othercmid = (int)$other->cmid;
        context_module::instance($this->othercmid);
        singleton_service::destroy_instance();
    }

    /**
     * Two words of a title that do not stand side by side, one of them of two letters.
     */
    public function test_two_words_of_a_title_resolve_the_option(): void {
        $result = booking_skill_support::resolve_single_option($this->cmid, 'ki aufbaukurs');

        $this->assertSame('ok', $result['status'], json_encode($result));
        $this->assertSame($this->options['KI im Unterricht Aufbaukurs (Baseline)'], (int)$result['optionid']);
    }

    /**
     * The order of the words does not matter, and neither does a third word of the title.
     */
    public function test_the_words_may_come_in_another_order(): void {
        foreach (['aufbaukurs ki', 'Aufbaukurs Unterricht KI', 'baseline aufbaukurs'] as $query) {
            $result = booking_skill_support::resolve_single_option($this->cmid, $query);

            $this->assertSame('ok', $result['status'], $query . ': ' . json_encode($result));
            $this->assertSame($this->options['KI im Unterricht Aufbaukurs (Baseline)'], (int)$result['optionid'], $query);
        }
    }

    /**
     * Every word of the request stands behind such a hit, so it is firm ground for a change as well.
     */
    public function test_all_words_are_enough_for_a_write(): void {
        $result = booking_skill_support::resolve_single_option($this->cmid, 'ki aufbaukurs', '', true);

        $this->assertSame('ok', $result['status'], json_encode($result));
        $this->assertSame($this->options['KI im Unterricht Aufbaukurs (Baseline)'], (int)$result['optionid']);
    }

    /**
     * Words that two titles hold stay a choice between those two.
     */
    public function test_words_shared_by_two_titles_stay_a_choice(): void {
        $result = booking_skill_support::resolve_single_option($this->cmid, 'unterricht baseline');

        $this->assertSame('ambiguity', $result['status'], json_encode($result));
        $this->assertSame('OPTION_AMBIGUOUS', $result['issue_code']);
    }

    /**
     * The words have to stand in ONE title: one word of each of two options names neither.
     */
    public function test_words_of_different_titles_are_no_hit(): void {
        $result = booking_skill_support::resolve_single_option($this->cmid, 'yoga aufbaukurs', '', true);

        $this->assertNotSame('ok', $result['status'], json_encode($result));
    }

    /**
     * The search over the whole site finds the activity of such an option.
     */
    public function test_the_site_wide_search_finds_the_activity_by_the_words(): void {
        $result = booking_skill_support::activity_for_option_query('ki aufbaukurs');

        $this->assertSame('ok', $result['status'], json_encode($result));
        $this->assertSame($this->cmid, (int)$result['cmid']);

        $result = booking_skill_support::activity_for_option_query('abend pilates');

        $this->assertSame('ok', $result['status'], json_encode($result));
        $this->assertSame($this->othercmid, (int)$result['cmid']);
    }

    /**
     * Site-wide, words that options of two activities hold are a question, as a shared phrase is.
     */
    public function test_the_site_wide_search_asks_when_two_activities_match(): void {
        $phrase = booking_skill_support::activity_for_option_query('am abend');
        $this->assertSame('ambiguous', $phrase['status'], json_encode($phrase));

        $words = booking_skill_support::activity_for_option_query('abend am');
        $this->assertSame('ambiguous', $words['status'], json_encode($words));
        $this->assertCount(2, $words['candidates']);
    }

    /**
     * Site-wide, a word inside a longer word and words of different titles find nothing.
     */
    public function test_the_site_wide_search_keeps_its_misses(): void {
        $this->assertSame('not_found', booking_skill_support::activity_for_option_query('ki abend')['status']);
        $this->assertSame('not_found', booking_skill_support::activity_for_option_query('yoga pilates')['status']);
        $this->assertSame('not_found', booking_skill_support::activity_for_option_query('gibt es nicht')['status']);
    }
}
