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

/**
 * Tells a script when the slide has been clicked or tapped.
 *
 * The viewer cancels the browser's default handling of a press on the
 * slide (it needs to, for its own dragging). Browsers differ in what that
 * does to a finger tap: some still send the "click" that every script here
 * listened for, some do not, and then tapping the slide to answer a
 * question or to place a pin does nothing. So a finger or pen tap is
 * recognised here from the press and release themselves, which every
 * browser sends, and the "click" is kept for the mouse.
 *
 * A tap is one finger, down and up within a short time, without moving
 * far: a drag (panning) or a second finger (pinching) is not a tap.
 *
 * @module     local_omeroembed/tap
 * @copyright  2026 University of Glasgow MVLS
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
(function() {
    'use strict';

    var MAX_MOVE = 10;
    var MAX_MS = 700;
    var CLICK_QUIET_MS = 700;

    /**
     * Calls handler(event) once for each click or tap on el. The event
     * always carries clientX and clientY.
     *
     * @param {HTMLElement} el
     * @param {Function} handler
     */
    window.localOmeroembedOnTap = function(el, handler) {
        var down = null;
        var active = {};
        var lasttap = 0;

        el.addEventListener('pointerdown', function(e) {
            if (e.pointerType === 'mouse') {
                return;
            }
            active[e.pointerId] = true;
            if (Object.keys(active).length > 1) {
                down = null;
                return;
            }
            down = {id: e.pointerId, x: e.clientX, y: e.clientY, time: Date.now()};
        }, true);

        var release = function(e) {
            delete active[e.pointerId];
        };
        window.addEventListener('pointercancel', function(e) {
            release(e);
            down = null;
        }, true);

        window.addEventListener('pointerup', function(e) {
            if (e.pointerType === 'mouse') {
                return;
            }
            release(e);
            var start = down;
            if (!start || start.id !== e.pointerId) {
                return;
            }
            down = null;
            var moved = Math.abs(e.clientX - start.x) > MAX_MOVE || Math.abs(e.clientY - start.y) > MAX_MOVE;
            if (moved || Date.now() - start.time > MAX_MS) {
                return;
            }
            lasttap = Date.now();
            handler(e);
        }, true);

        el.addEventListener('click', function(e) {
            // The browser's own click for a tap that was already handled above.
            if (Date.now() - lasttap < CLICK_QUIET_MS) {
                return;
            }
            handler(e);
        });
    };
})();
