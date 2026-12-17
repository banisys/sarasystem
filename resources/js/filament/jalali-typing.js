// Typing in the admin panel's Jalali date fields (ADR 0233). The component sits
// on the text input inside the package's picker and uses that picker's state.
import { parse, toGregorian, toLatinDigits } from '@/jalali.js';

const widths = [4, 2, 2, 2, 2, 2];
const separators = ['/', '/', ' ', ':', ':'];
// A first digit above these can only be a whole month, day, hour, minute or second.
const maxFirstDigit = [9, 1, 3, 2, 5, 5];

const pad = (number) => String(number).padStart(2, '0');

// "14050701" → "1405/07/01": puts the separators in while typing at the end of the text.
export function mask(text, groupCount) {
    const groups = [''];
    const isFull = () => groups.at(-1).length === widths[groups.length - 1];
    const next = () => groups.length < groupCount && groups.push('');

    for (const character of text) {
        const index = groups.length - 1;

        if (/\d/.test(character)) {
            if (isFull()) break;
            groups[index] += character;
            if (index > 0 && groups[index].length === 1 && Number(character) > maxFirstDigit[index]) {
                groups[index] = `0${character}`;
            }
            if (isFull()) next();
        } else if (index > 0 && groups[index].length === 1) {
            groups[index] = `0${groups[index]}`;
            next();
        }
    }

    return groups.map((group, index) => (index ? separators[index - 1] : '') + group).join('');
}

// "1405/7/1 8:30" → { date: "2026-09-23", time: "08:30:00" | null }, or null when there is no such date.
export function parseTyped(text, hasTime) {
    const matches = toLatinDigits(text).trim().replace(/[.-]/g, '/').match(/^(\d{4}\/\d{1,2}\/\d{1,2})(?:\s+(\d{1,2}):(\d{1,2})(?::(\d{1,2}))?)?$/);
    const day = matches ? parse(matches[1]) : null;

    // Outside these years it is most likely a Gregorian date.
    if (!day || day.year < 1200 || day.year > 1599) return null;

    const time = matches[2] === undefined ? null : [matches[2], matches[3], matches[4] ?? 0].map(Number);
    if (time && (!hasTime || time[0] > 23 || time[1] > 59 || time[2] > 59)) return null;

    return {
        date: toGregorian(day.year, day.month, day.day).toISOString().slice(0, 10),
        time: time ? time.map(pad).join(':') : null,
    };
}

function jalaliTyping({ displayFormat }) {
    const hasTime = displayFormat.includes('H');
    const groupCount = hasTime ? (displayFormat.includes('s') ? 6 : 5) : 3;
    const fullLength = [, , , 10, , 16, 19][groupCount];

    return {
        isTyping: false,

        openPanel() {
            if (!this.isOpen()) this.togglePanelVisibility();
        },

        typed(event) {
            const input = event.target;
            const caret = input.selectionStart;
            const raw = toLatinDigits(input.value).replace(/[.,٫،\-]/g, '/').replace(/[^\d/: ]/g, '');
            const isAppending = caret === input.value.length && !event.inputType?.startsWith('delete');
            const value = isAppending ? mask(raw, groupCount) : raw;

            input.value = value;
            if (!isAppending) input.setSelectionRange(caret, caret);
            this.displayText = value;
            this.isTyping = true;

            if (value.length === fullLength) this.save(parseTyped(value, hasTime));
        },

        // Saves what was typed; something that isn't an allowed date goes back to the saved one.
        commit() {
            if (!this.isTyping) return;

            this.isTyping = false;
            if (this.displayText.trim() === '') {
                this.clearState();
            } else {
                this.save(parseTyped(this.displayText.replace(/[\s:/]+$/, ''), hasTime));
            }
            this.setDisplayText();
        },

        save(typed) {
            if (!typed) return;

            const time = typed.time ?? (hasTime ? [this.hour, this.minute, this.second].map((part) => pad(part ?? 0)).join(':') : '00:00:00');
            const state = `${typed.date} ${time}`;

            if (!this.isAllowed(state)) return;
            if (String(this.state ?? '').replace('T', ' ').slice(0, hasTime ? 19 : 10) !== state.slice(0, hasTime ? 19 : 10)) {
                this.state = state;
            }
            // The calendar follows the typed date.
            this.focusedDate = this.getSelectedDate();
        },

        isAllowed(state) {
            const length = hasTime ? 19 : 10;
            const normalize = (value) => (value.length === 10 ? `${value} 00:00:00` : value.replace('T', ' ')).slice(0, length);
            const { minDate, maxDate, disabledDates } = this.$refs;
            const value = state.slice(0, length);

            return !(minDate?.value && value < normalize(minDate.value))
                && !(maxDate?.value && value > normalize(maxDate.value))
                && !JSON.parse(disabledDates?.value || '[]').some((date) => String(date).slice(0, 10) === state.slice(0, 10));
        },

        // Enter: saves the typed date, or picks the day highlighted with the arrow keys.
        confirm() {
            if (this.isTyping) {
                this.commit();
            } else if (this.isOpen()) {
                this.selectDate();
            } else {
                this.openPanel();
                return;
            }
            this.$refs.panel.close();
        },

        moveHighlight(direction, byWeek) {
            this.commit();
            this.openPanel();
            this.focusedDate = this.focusedDate.add(direction * (byWeek ? 7 : 1), 'day');
        },
    };
}

// Shows the calendar in the browser's top layer while x-float has it open, so a
// short dialog or a glass pane can't cut it off.
function topLayer(panel, _, { cleanup }) {
    const observer = new MutationObserver(() => {
        const isShown = panel.style.display === 'block';
        if (panel.isConnected && isShown !== panel.matches(':popover-open')) panel.togglePopover(isShown);
    });

    observer.observe(panel, { attributeFilter: ['style'] });
    cleanup(() => observer.disconnect());
}

document.addEventListener('alpine:init', () => {
    window.Alpine.data('saraJalaliTyping', jalaliTyping);
    window.Alpine.directive('sara-top-layer', topLayer);
});
