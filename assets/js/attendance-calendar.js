(() => {
    'use strict';

    const weekdays = ['T2', 'T3', 'T4', 'T5', 'T6', 'T7', 'CN'];
    const stateLabels = {
        'on-time': 'Đúng giờ',
        late: 'Đi muộn',
        early: 'Về sớm',
        leave: 'Nghỉ phép',
        'partial-leave': 'Nghỉ phép một phần',
        absent: 'Nghỉ không phép',
        incomplete: 'Chưa check-out',
        unrecorded: 'Chưa ghi nhận',
        weekend: 'Cuối tuần',
        'holiday-off': 'Nghỉ lễ',
        'holiday-worked': 'Đi làm ngày lễ',
        'makeup-workday': 'Ngày làm bù',
    };
    const stateAliases = {
        complete: 'on-time',
        working: 'incomplete',
    };
    const defaultLegend = [
        ['on-time', 'Đúng giờ'],
        ['late', 'Đi muộn'],
        ['early', 'Về sớm'],
        ['leave', 'Nghỉ phép'],
        ['partial-leave', 'Nghỉ phép một phần'],
        ['absent', 'Nghỉ không phép'],
        ['incomplete', 'Chưa check-out'],
        ['holiday-off', 'Nghỉ lễ'],
        ['holiday-worked', 'Đi làm ngày lễ'],
        ['makeup-workday', 'Ngày làm bù'],
        ['unrecorded', 'Chưa ghi nhận'],
    ];
    const holidayCache = new Map();
    const isValidHoliday = (holiday, year) =>
        holiday &&
        typeof holiday.date === 'string' &&
        /^\d{4}-\d{2}-\d{2}$/.test(holiday.date) &&
        new Date(`${holiday.date}T00:00:00Z`).toISOString().slice(0, 10) === holiday.date &&
        holiday.date.startsWith(`${year}-`) &&
        typeof holiday.name === 'string' &&
        holiday.name.trim() !== '';

    const loadHolidayYear = async (year) => {
        if (holidayCache.has(year)) return holidayCache.get(year);
        const request = (async () => {
            const result = await window.lumiCineApi('holidays', { query: { year } });
            if (!Array.isArray(result.holidays)) {
                throw new Error('Dữ liệu ngày nghỉ trong database không hợp lệ.');
            }
            const manualHolidays = result.holidays.map((holiday) => ({
                ...holiday,
                type: holiday.type === 'workday' ? 'workday' : 'holiday',
                source: 'manual',
            }));
            if (!manualHolidays.every((holiday) => isValidHoliday(holiday, year))) {
                throw new Error('Danh sách ngày nghỉ trong database có dữ liệu không hợp lệ.');
            }

            let publicHolidays = [];
            let warning = '';
            try {
                const controller = new AbortController();
                const timeoutId = window.setTimeout(() => controller.abort(), 10000);
                let response;
                try {
                    response = await fetch(`https://date.nager.at/api/v3/PublicHolidays/${year}/VN`, {
                        headers: { Accept: 'application/json' },
                        signal: controller.signal,
                    });
                } finally {
                    window.clearTimeout(timeoutId);
                }
                if (!response.ok) throw new Error(`API trả về mã HTTP ${response.status}.`);
                const payload = await response.json();
                if (!Array.isArray(payload) || !payload.every((holiday) =>
                    holiday && typeof holiday.date === 'string'
                    && typeof (holiday.localName || holiday.name) === 'string')) {
                    throw new Error('Dữ liệu API ngày lễ không đúng định dạng.');
                }
                publicHolidays = payload.map((holiday) => ({
                    date: holiday.date,
                    name: holiday.localName || holiday.name,
                    type: 'holiday',
                    source: 'api',
                }));
                if (!publicHolidays.every((holiday) => isValidHoliday(holiday, year))) {
                    throw new Error('API trả về ngày lễ không hợp lệ.');
                }
            } catch (error) {
                warning = `Không tải được ngày lễ ${year} từ Nager.Date (${error instanceof Error ? error.message : 'lỗi không xác định'}); đang dùng ngày nghỉ trong database.`;
            }

            const entries = new Map();
            [...publicHolidays, ...manualHolidays].forEach((holiday) => {
                if (!entries.has(holiday.date)) entries.set(holiday.date, holiday);
            });
            return { entries: [...entries.values()], warning };
        })();
        holidayCache.set(year, request);
        try {
            return await request;
        } catch (error) {
            holidayCache.delete(year);
            throw error;
        }
    };

    const loadHolidays = async (start, end) => {
        if (!/^\d{4}-\d{2}-\d{2}$/.test(start) || !/^\d{4}-\d{2}-\d{2}$/.test(end) || start > end) {
            throw new Error('Khoảng thời gian lịch chấm công không hợp lệ.');
        }
        const firstYear = Number(start.slice(0, 4));
        const lastYear = Number(end.slice(0, 4));
        const yearlyResults = await Promise.all(
            Array.from({ length: lastYear - firstYear + 1 }, (_, index) => loadHolidayYear(firstYear + index))
        );
        return {
            entries: yearlyResults.flatMap((result) => result.entries)
                .filter((holiday) => holiday.date >= start && holiday.date <= end),
            warnings: yearlyResults.map((result) => result.warning).filter(Boolean),
        };
    };

    const create = ({ days, legend = defaultLegend, ariaLabel }) => {
        const fragment = document.createDocumentFragment();
        const legendElement = document.createElement('div');
        legendElement.className = 'calendar-legend';
        legend.forEach(([stateName, label]) => {
            const item = document.createElement('span');
            item.className = `calendar-legend-item calendar-legend-${stateName}`;
            const marker = document.createElement('i');
            marker.className = `calendar-legend-marker calendar-marker-${stateName}`;
            marker.setAttribute('aria-hidden', 'true');
            item.append(marker, document.createTextNode(label));
            legendElement.append(item);
        });
        fragment.append(legendElement);

        const calendar = document.createElement('div');
        calendar.className = 'attendance-calendar';
        calendar.setAttribute('role', 'grid');
        calendar.setAttribute('aria-label', ariaLabel);
        weekdays.forEach((label) => {
            const weekday = document.createElement('div');
            weekday.className = 'calendar-weekday';
            weekday.setAttribute('role', 'columnheader');
            weekday.textContent = label;
            calendar.append(weekday);
        });

        days.forEach((day) => {
            const cell = document.createElement('div');
            cell.setAttribute('role', 'gridcell');
            if (!day) {
                cell.className = 'calendar-day calendar-day-empty';
                calendar.append(cell);
                return;
            }

            const canonicalState = stateAliases[day.state] || day.state;
            const stateName = stateLabels[canonicalState] ? canonicalState : 'unrecorded';
            cell.className = `calendar-day calendar-day-${stateName}${day.makeupWorkday ? ' calendar-day-makeup-workday' : ''}`;
            const dayNumber = document.createElement('span');
            dayNumber.className = 'calendar-day-number';
            dayNumber.textContent = day.dateLabel;
            const times = document.createElement('span');
            times.className = day.checkIn || day.checkOut
                ? 'calendar-day-times'
                : 'calendar-day-times calendar-day-times-empty';
            times.textContent = `Vào ${day.checkIn || '--:--'} · Ra ${day.checkOut || '--:--'}`;

            const state = document.createElement('span');
            state.className = 'calendar-day-state';
            let stateText = day.stateLabel
                || (day.makeupWorkday
                    ? stateName === 'unrecorded' || stateName === 'makeup-workday'
                        ? 'Ngày làm bù'
                        : `Làm bù · ${stateLabels[stateName]}`
                    : day.holidayName
                        ? `${stateName === 'holiday-worked' ? 'Đi làm · ' : 'Nghỉ lễ · '}${day.holidayName}`
                        : stateLabels[stateName]);
            const notes = [];
            if (day.lateMinutes) notes.push(`Muộn ${day.lateMinutes} phút`);
            if (day.earlyMinutes) notes.push(`Về sớm ${day.earlyMinutes} phút`);
            if (notes.length > 0) {
                const notesPrefix = day.makeupWorkday
                    ? 'Làm bù · '
                    : stateName === 'holiday-worked' && day.holidayName
                        ? `Đi làm · ${day.holidayName} · `
                        : '';
                stateText = `${notesPrefix}${notes.join(' · ')}`;
            }
            state.textContent = stateText;
            cell.append(dayNumber, times, state);
            cell.setAttribute(
                'aria-label',
                day.ariaLabel || `${day.fullDate || day.dateLabel}: ${stateText}`
            );
            if (day.holidayName) cell.title = day.holidayName;
            calendar.append(cell);
        });

        fragment.append(calendar);
        return fragment;
    };

    window.lumiCineAttendanceCalendar = Object.freeze({ create, loadHolidays });
})();
