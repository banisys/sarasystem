import { monthNames, toGregorian, toJalali, toPersianDigits } from '@/jalali.js';

/**
 * Term and grading-period ranges on a shared Jalali axis (ADR 0170).
 */

const DAY = 86_400_000;
const NS = 'http://www.w3.org/2000/svg';
const ROW_HEIGHT = 44;
const BAR_HEIGHT = 30;
const PERIOD_HEIGHT = 22;
const PERIOD_GAP = 4;
const AXIS_HEIGHT = 53;
const SIDE = 18;
const MIN_WIDTH = 620;
const MAX_TIME_WIDTH = 12_000;
const MONTH_WIDTH = 100;
const DRAG_THRESHOLD = 4;
const TODAY_PILL_WIDTH = 56;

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

function domain(rows, range, today) {
    const earliest = Math.min(...rows.map((row) => row.start));
    const latest = Math.max(...rows.map((row) => row.end));
    const from = range === 'all' ? Math.min(earliest, today) : Math.max(earliest, latest - (range === '1y' ? 365 : 730) * DAY);
    const to = range === 'all' ? Math.max(latest, today) : latest;
    const pad = Math.max((to - from) * 0.015, DAY);

    return { from: from - pad, to: to + pad };
}

function layoutBars(rows, from, to, markX) {
    const visible = rows
        .filter((row) => row.end >= from && row.start <= to)
        .map((row) => {
            const left = markX(Math.max(row.start, from));
            const right = Math.max(left + 4, markX(Math.min(row.end, to)));

            return { ...row, left, right };
        });
    const terms = new Map(visible.filter((row) => row.kind === 'term').map((term) => [term.id, { term, periods: [] }]));
    const standalonePeriods = [];

    for (const row of visible) {
        if (row.kind === 'score-period') {
            const periods = terms.get(row.term_id)?.periods ?? standalonePeriods;
            periods.push(row);
        }
    }

    const bars = [];
    let y = (ROW_HEIGHT - BAR_HEIGHT) / 2;

    for (const { term, periods } of terms.values()) {
        const laneEnds = [];
        const periodBars = periods.map((period) => {
            const available = laneEnds.findIndex((end) => end + PERIOD_GAP <= period.left);
            const lane = available < 0 ? laneEnds.length : available;
            laneEnds[lane] = period.right;

            return { ...period, y: y + BAR_HEIGHT + lane * (PERIOD_HEIGHT + PERIOD_GAP), height: PERIOD_HEIGHT };
        });
        const extraHeight = laneEnds.length * (PERIOD_HEIGHT + PERIOD_GAP);
        bars.push({ ...term, y, height: BAR_HEIGHT + extraHeight }, ...periodBars);
        y += ROW_HEIGHT + extraHeight;
    }

    for (const period of standalonePeriods) {
        bars.push({ ...period, y, height: BAR_HEIGHT });
        y += ROW_HEIGHT;
    }

    return { bars, height: Math.max(ROW_HEIGHT, y) + 3 };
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
    const scroll = plot.closest('.tt-scroll');
    const listeners = new AbortController();
    const { signal } = listeners;
    const termTitles = new Map(data.terms.map((term) => [term.id, term.title]));
    const rows = [
        ...data.terms.map((term) => ({ ...term, kind: 'term' })),
        ...data.score_periods.map((period) => ({ ...period, kind: 'score-period' })),
    ].map((row) => ({ ...row, start: at(row.starts_on), end: at(row.ends_on) }));
    const today = at(data.today);

    let range = 'all';
    let observer = null;
    let frame = 0;
    let opened = null;
    let drag = null;
    let hasPanned = false;

    function describe(item) {
        const title = document.createElement('div');
        title.className = 'font-semibold text-gray-900 dark:text-white';
        title.textContent = item.title;

        const dates = document.createElement('div');
        dates.className = 'mt-1 text-gray-600 dark:text-gray-300';
        dates.textContent = `${item.starts_label} تا ${item.ends_label}`;

        const facts = document.createElement('div');
        facts.className = 'mt-1 text-gray-500 dark:text-gray-400';
        facts.textContent = item.kind === 'score-period'
            ? ['دوره‌ی نمره‌دهی', termTitles.get(item.term_id)].filter(Boolean).join(' · ')
            : `${item.weeks} هفته (${item.days} روز) · ${item.classrooms} کلاس · ${item.is_active ? 'فعال' : 'غیرفعال'}`;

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

    function open(item, clientX, clientY) {
        tooltip.replaceChildren(...describe(item));
        tooltip.classList.remove('hidden');

        place(clientX, clientY);
    }

    function close() {
        tooltip.classList.add('hidden');
        opened?.classList.remove('tt-row--on');
        opened = null;
    }

    function watch(row, item) {
        row.addEventListener('pointerenter', (event) => {
            if (event.pointerType === 'touch') {
                return;
            }

            opened = row;
            row.classList.add('tt-row--on');
            open(item, event.clientX, event.clientY);
        });
        row.addEventListener('pointerdown', (event) => {
            if (event.pointerType === 'touch') {
                opened = row;
                row.classList.add('tt-row--on');
                open(item, event.clientX, event.clientY);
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
            open(item, box.left + box.width / 2, box.top);
        });
        row.addEventListener('blur', close);
    }

    function drawAxis(w, markX, marks, from, to) {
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
            const gap = mark.major ? 56 : 76;

            if (x - lastLabelX < gap) {
                return;
            }

            lastLabelX = x;

            svg.append(node('text', {
                x,
                y: 44,
                class: `tt-tick${mark.major ? ' tt-tick--major' : ''}`,
                'text-anchor': x < 22 ? 'start' : x > w - 22 ? 'end' : 'middle',
            }, mark.label));
        });

        if (today >= from && today <= to) {
            const pillX = Math.min(Math.max(markX(today) - TODAY_PILL_WIDTH / 2, 4), w - TODAY_PILL_WIDTH - 4);

            svg.append(
                node('rect', { x: pillX, y: 4, width: TODAY_PILL_WIDTH, height: 23, rx: 11.5, class: 'tt-today-pill' }),
                node('text', { x: pillX + TODAY_PILL_WIDTH / 2, y: 16, class: 'tt-today-text', 'dominant-baseline': 'middle', 'text-anchor': 'middle' }, 'امروز'),
            );
        }

        axis.replaceChildren(svg);
    }

    function draw() {
        if (rows.length === 0) {
            return;
        }

        const { from, to } = domain(rows, range, today);
        const viewportWidth = scroll.clientWidth;
        const timeWidth = Math.ceil((to - from) / (30 * DAY) * MONTH_WIDTH) + SIDE * 2;
        const baseWidth = Math.max(MIN_WIDTH, viewportWidth, Math.min(MAX_TIME_WIDTH, timeWidth));
        const baseX = (time) => SIDE + ((time - from) / (to - from)) * (baseWidth - SIDE * 2);
        const showsToday = today >= from && today <= to;
        // Allow today to reach the middle even when it is near either end of the axis.
        const leftPadding = showsToday ? Math.max(0, Math.ceil(viewportWidth / 2 - baseX(today))) : 0;
        const rightPadding = showsToday ? Math.max(0, Math.ceil(viewportWidth / 2 - (baseWidth - baseX(today)))) : 0;
        const w = baseWidth + leftPadding + rightPadding;
        const markX = (time) => baseX(time) + leftPadding;
        const marks = ticks(from, to);
        const { bars, height } = layoutBars(rows, from, to, markX);

        axis.style.width = `${w}px`;
        plot.style.width = `${w}px`;

        drawAxis(w, markX, marks, from, to);

        const svg = node('svg', {
            width: w,
            height,
            viewBox: `0 0 ${w} ${height}`,
            class: 'tt-svg tt-rows-svg',
            role: 'img',
            'aria-label': plot.getAttribute('aria-label'),
        });

        marks.forEach((mark) => {
            svg.append(node('line', {
                x1: markX(mark.time), y1: 0, x2: markX(mark.time), y2: height,
                class: `tt-grid${mark.major ? ' tt-grid--major' : ''}`,
            }));
        });

        if (showsToday) {
            svg.append(node('line', { x1: markX(today), y1: 0, x2: markX(today), y2: height, class: 'tt-today' }));
        }

        bars.forEach((item) => {
            const { y, left, right, height: barHeight } = item;
            const isScorePeriod = item.kind === 'score-period';
            const tone = isScorePeriod ? 'score-period' : item.is_active ? 'active' : 'inactive';
            const row = node('g', {
                class: 'tt-row',
                tabindex: 0,
                role: 'img',
                'aria-label': `${isScorePeriod ? 'دوره‌ی نمره‌دهی' : 'ترم آموزشی'}، ${item.title}: ${item.starts_label} تا ${item.ends_label}`,
            });

            row.append(node('rect', {
                x: left, y, width: right - left, height: barHeight, rx: 6,
                class: `tt-bar tt-bar--${tone}${item.is_current ? ' tt-bar--current' : ''}`,
            }));

            if (right - left >= 72) {
                const labelHeight = Math.min(BAR_HEIGHT, barHeight);
                const clipId = `tt-clip-${item.kind}-${item.id}`;
                const clip = node('clipPath', { id: clipId });
                clip.append(node('rect', { x: left + 5, y, width: right - left - 10, height: labelHeight }));

                row.append(
                    clip,
                    node('text', {
                        x: right - 8, y: y + labelHeight / 2 + 0.5, 'text-anchor': 'end',
                        'dominant-baseline': 'middle', class: 'tt-bar-label', 'clip-path': `url(#${clipId})`,
                    }, item.title),
                );
            }

            watch(row, item);
            svg.append(row);
        });

        plot.replaceChildren(svg);
        scroll.classList.toggle('tt-scroll--pannable', w > scroll.clientWidth);

        if (!hasPanned) {
            // In the RTL scroll container, zero is the right edge.
            scroll.scrollLeft = showsToday ? markX(today) + scroll.clientWidth / 2 - w : 0;
        }
    }

    function setRange(next) {
        range = next;
        hasPanned = false;
        close();
        draw();
    }

    function startDrag(event) {
        if (drag || !event.isPrimary || event.button !== 0
            || scroll.scrollWidth <= scroll.clientWidth || !event.target.closest('.tt-svg')) {
            return;
        }

        drag = { pointerId: event.pointerId, x: event.clientX, scrollLeft: scroll.scrollLeft, active: false };
    }

    function moveDrag(event) {
        if (drag?.pointerId !== event.pointerId) {
            return;
        }

        const distance = event.clientX - drag.x;
        if (!drag.active) {
            if (Math.abs(distance) < DRAG_THRESHOLD) {
                return;
            }

            drag.active = true;
            hasPanned = true;
            scroll.setPointerCapture(event.pointerId);
            scroll.classList.add('tt-scroll--dragging');
            close();
        }

        scroll.scrollLeft = drag.scrollLeft - distance;
    }

    function stopDrag(event) {
        if (drag?.pointerId === event.pointerId) {
            drag = null;
            scroll.classList.remove('tt-scroll--dragging');
        }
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

    document.addEventListener('pointerdown', onDismiss, { signal });
    scroll.addEventListener('pointerdown', startDrag, { signal });
    scroll.addEventListener('pointermove', moveDrag, { signal });
    scroll.addEventListener('scroll', close, { signal });
    scroll.addEventListener('lostpointercapture', stopDrag, { signal });
    window.addEventListener('pointerup', stopDrag, { signal });
    window.addEventListener('pointercancel', stopDrag, { signal });

    if (typeof ResizeObserver !== 'undefined') {
        observer = new ResizeObserver(redraw);
        observer.observe(scroll);
    }

    draw();

    return {
        setRange,
        destroy() {
            observer?.disconnect();
            cancelAnimationFrame(frame);
            listeners.abort();
            if (drag?.active && scroll.hasPointerCapture(drag.pointerId)) {
                scroll.releasePointerCapture(drag.pointerId);
            }
            scroll.classList.remove('tt-scroll--dragging', 'tt-scroll--pannable');
            axis.replaceChildren();
            plot.replaceChildren();
        },
    };
}
