import { monthNames, toGregorian, toJalali, toPersianDigits } from '@/jalali.js';

/**
 * The terms' time ranges on one chart (ADR 0170), drawn when the modal
 * opens: a row per term over a Jalali axis, with today marked. The range
 * buttons zoom to the last one or two years of terms.
 */

const DAY = 86_400_000;
const NS = 'http://www.w3.org/2000/svg';
const ROW_HEIGHT = 30;
const BAR_HEIGHT = 18;
const AXIS_HEIGHT = 34;
const SIDE = 18;
const MIN_WIDTH = 620;
const TODAY_PILL_WIDTH = 42;

function at(iso) {
    const [year, month, day] = iso.split('-').map(Number);

    return Date.UTC(year, month - 1, day);
}

function node(name, attributes = {}, text = null) {
    const element = document.createElementNS(NS, name);

    Object.entries(attributes).forEach(([key, value]) => element.setAttribute(key, String(value)));

    if (text !== null) {
        element.textContent = text;
    }

    return element;
}

function domain(terms, range) {
    const earliest = Math.min(...terms.map((term) => term.start));
    const latest = Math.max(...terms.map((term) => term.end));
    const from = range === 'all' ? earliest : Math.max(earliest, latest - (range === '1y' ? 365 : 730) * DAY);
    const pad = Math.max((latest - from) * 0.015, DAY);

    return { from: from - pad, to: latest + pad };
}

// A month per tick for a range of a few years, a Jalali year per tick otherwise.
function ticks(from, to) {
    const first = toJalali(new Date(from));
    const last = toJalali(new Date(to));
    const byMonth = (to - from) / DAY <= 1200;
    const marks = [];

    let year = first.year;
    let month = byMonth ? first.month : 1;
    let guard = 0;

    while ((year < last.year || (year === last.year && month <= last.month)) && guard++ < 400) {
        const date = toGregorian(year, month, 1);

        if (date !== null && date.getTime() >= from) {
            marks.push({
                time: date.getTime(),
                label: month === 1 ? toPersianDigits(year) : monthNames[month - 1],
                major: month === 1,
            });
        }

        if (byMonth) {
            month = month === 12 ? 1 : month + 1;
            year += month === 1 ? 1 : 0;
        } else {
            year += 1;
        }
    }

    return marks;
}

export function mountTermTimeline({ axis, plot, tooltip }, data) {
    const terms = data.terms.map((term) => ({ ...term, start: at(term.starts_on), end: at(term.ends_on) }));
    const today = at(data.today);

    let range = 'all';
    let observer = null;
    let frame = 0;
    let opened = null;

    function width() {
        const scroll = plot.closest('.tt-scroll');

        return Math.max(MIN_WIDTH, (scroll?.clientWidth ?? MIN_WIDTH) - 2);
    }

    function describe(term) {
        const title = document.createElement('div');
        title.className = 'font-semibold text-gray-900 dark:text-white';
        title.textContent = term.title;

        const dates = document.createElement('div');
        dates.className = 'mt-1 text-gray-600 dark:text-gray-300';
        dates.textContent = `${term.starts_label} تا ${term.ends_label}`;

        const facts = document.createElement('div');
        facts.className = 'mt-1 text-gray-500 dark:text-gray-400';
        facts.textContent = `${term.weeks} هفته (${term.days} روز) · ${term.classrooms} کلاس · ${term.is_active ? 'فعال' : 'غیرفعال'}`;

        return [title, dates, facts];
    }

    function place(clientX, clientY) {
        const anchor = tooltip.offsetParent.getBoundingClientRect();
        const left = clientX - anchor.left;
        const top = clientY - anchor.top;
        const box = tooltip.getBoundingClientRect();

        let x = left + 16;
        if (x + box.width > anchor.width - 8) {
            x = left - box.width - 16;
        }

        let y = top + 18;
        if (y + box.height > anchor.height - 8) {
            y = top - box.height - 12;
        }

        tooltip.style.left = `${Math.max(8, x)}px`;
        tooltip.style.top = `${Math.max(8, y)}px`;
    }

    function open(term, clientX, clientY) {
        tooltip.replaceChildren(...describe(term));
        tooltip.classList.remove('hidden');

        place(clientX, clientY);
    }

    function close() {
        tooltip.classList.add('hidden');
        opened?.classList.remove('tt-row--on');
        opened = null;
    }

    function watch(row, term) {
        row.addEventListener('pointerenter', (event) => {
            if (event.pointerType === 'touch') {
                return;
            }

            opened = row;
            row.classList.add('tt-row--on');
            open(term, event.clientX, event.clientY);
        });
        row.addEventListener('pointerdown', (event) => {
            if (event.pointerType === 'touch') {
                opened = row;
                row.classList.add('tt-row--on');
                open(term, event.clientX, event.clientY);
            }
        });
        row.addEventListener('pointermove', (event) => {
            if (opened === row) {
                place(event.clientX, event.clientY);
            }
        });
        row.addEventListener('pointerleave', close);
        row.addEventListener('focus', () => {
            const box = row.getBoundingClientRect();

            opened = row;
            row.classList.add('tt-row--on');
            open(term, box.left + box.width / 2, box.top);
        });
        row.addEventListener('blur', close);
    }

    function drawAxis(markX, marks, from, to) {
        const w = width();
        let lastLabelX = -Infinity;
        const svg = node('svg', {
            width: w,
            height: AXIS_HEIGHT,
            viewBox: `0 0 ${w} ${AXIS_HEIGHT}`,
            class: 'tt-svg tt-axis-svg',
            'aria-hidden': 'true',
        });

        marks.forEach((mark) => {
            const x = markX(mark.time);
            const gap = mark.major ? 40 : 54;

            if (x - lastLabelX < gap) {
                return;
            }

            lastLabelX = x;

            svg.append(node('text', {
                x,
                y: 28,
                class: `tt-tick${mark.major ? ' tt-tick--major' : ''}`,
                'text-anchor': x < 22 ? 'start' : x > w - 22 ? 'end' : 'middle',
            }, mark.label));
        });

        if (today >= from && today <= to) {
            const pillX = Math.min(Math.max(markX(today) - TODAY_PILL_WIDTH / 2, 4), w - TODAY_PILL_WIDTH - 4);

            svg.append(
                node('rect', { x: pillX, y: 4, width: TODAY_PILL_WIDTH, height: 15, rx: 7.5, class: 'tt-today-pill' }),
                node('text', { x: pillX + TODAY_PILL_WIDTH / 2, y: 15, class: 'tt-today-text', 'text-anchor': 'middle' }, 'امروز'),
            );
        }

        axis.replaceChildren(svg);
    }

    function draw() {
        if (terms.length === 0) {
            return;
        }

        const w = width();
        const { from, to } = domain(terms, range);
        const markX = (time) => SIDE + ((time - from) / (to - from)) * (w - SIDE * 2);
        const marks = ticks(from, to);
        const visible = terms.filter((term) => term.end >= from && term.start <= to);
        const height = Math.max(ROW_HEIGHT, visible.length * ROW_HEIGHT) + 10;

        axis.style.width = `${w}px`;
        plot.style.width = `${w}px`;

        drawAxis(markX, marks, from, to);

        const svg = node('svg', {
            width: w,
            height,
            viewBox: `0 0 ${w} ${height}`,
            class: 'tt-svg tt-rows-svg',
            role: 'img',
            'aria-label': 'بازه‌ی زمانی ترم‌های آموزشی',
        });

        marks.forEach((mark) => {
            svg.append(node('line', {
                x1: markX(mark.time), y1: 0, x2: markX(mark.time), y2: height,
                class: `tt-grid${mark.major ? ' tt-grid--major' : ''}`,
            }));
        });

        if (today >= from && today <= to) {
            svg.append(node('line', { x1: markX(today), y1: 0, x2: markX(today), y2: height, class: 'tt-today' }));
        }

        visible.forEach((term, index) => {
            const y = index * ROW_HEIGHT + (ROW_HEIGHT - BAR_HEIGHT) / 2;
            const left = markX(term.start);
            const right = Math.max(left + 4, markX(term.end));
            const row = node('g', {
                class: 'tt-row',
                tabindex: 0,
                role: 'img',
                'aria-label': `${term.title}: ${term.starts_label} تا ${term.ends_label}`,
            });

            row.append(node('rect', {
                x: left, y, width: right - left, height: BAR_HEIGHT, rx: 6,
                class: `tt-bar ${term.is_active ? 'tt-bar--active' : 'tt-bar--inactive'}${term.is_current ? ' tt-bar--current' : ''}`,
            }));

            if (right - left >= 72) {
                const clipId = `tt-clip-${term.id}`;
                const clip = node('clipPath', { id: clipId });
                clip.append(node('rect', { x: left + 5, y, width: right - left - 10, height: BAR_HEIGHT }));

                row.append(
                    clip,
                    node('text', {
                        x: right - 8, y: y + BAR_HEIGHT / 2 + 0.5, 'text-anchor': 'end',
                        'dominant-baseline': 'middle', class: 'tt-bar-label', 'clip-path': `url(#${clipId})`,
                    }, term.title),
                );
            }

            watch(row, term);
            svg.append(row);
        });

        plot.replaceChildren(svg);
    }

    function setRange(next) {
        range = next;
        close();
        draw();
    }

    function redraw() {
        cancelAnimationFrame(frame);
        frame = requestAnimationFrame(draw);
    }

    function onDismiss(event) {
        if (opened !== null && !opened.contains(event.target)) {
            close();
        }
    }

    document.addEventListener('pointerdown', onDismiss);

    if (typeof ResizeObserver !== 'undefined') {
        observer = new ResizeObserver(redraw);
        observer.observe(plot.closest('.tt-scroll') ?? axis);
    }

    draw();

    return {
        setRange,
        destroy() {
            observer?.disconnect();
            cancelAnimationFrame(frame);
            document.removeEventListener('pointerdown', onDismiss);
            axis.replaceChildren();
            plot.replaceChildren();
        },
    };
}
