// Booking: pick a mechanic for one or more times, and keep the picks when the date changes.
const booking = document.getElementById('booking');
if (booking) {
    const date = booking.elements.appointment_date;
    const status = document.getElementById('board-status');
    const submit = document.getElementById('book');
    const text = JSON.parse(booking.dataset.text);
    const oneLabel = submit.textContent;
    const picks = () => [...booking.querySelectorAll('#board input:checked')];

    // Shows one box per picked time, and counts them on the button.
    const showPicks = () => {
        const byHour = Object.fromEntries(picks().map((p) => [p.dataset.hour, p.dataset.who]));
        for (const job of document.querySelectorAll('.job')) {
            const who = byHour[job.dataset.hour];
            job.hidden = !who;
            if (who) job.querySelector('[data-who]').textContent = who;
        }
        for (const radio of booking.querySelectorAll('#board input')) radio.dataset.on = radio.checked ? '1' : '';
        const count = picks().length;
        submit.textContent = count > 1 ? text.many.replace(':count', count) : oneLabel;
    };

    // Only the mechanics who handle something that was ticked are shown. Nothing ticked shows everyone.
    const filterBoard = () => {
        const needs = [...booking.querySelectorAll('[name="need[]"]:checked')].map((n) => n.value);
        const rows = [...booking.querySelectorAll('.board-row')];
        for (const row of rows) row.hidden = needs.length > 0 && !needs.some((n) => row.dataset.services.split(' ').includes(n));
        const none = document.getElementById('no-match');
        if (none) none.hidden = !rows.length || rows.some((row) => !row.hidden);
    };
    document.getElementById('needs')?.addEventListener('change', filterBoard);

    const unpick = (radio) => {
        radio.checked = false;
        showPicks();
    };

    booking.addEventListener('click', (event) => {
        // Radios cannot be switched off by themselves: a second click on a pick removes it.
        if (event.target.matches('#board input')) {
            status.textContent = '';
            // The change page always needs one time, so there a pick cannot be removed.
            if (event.target.dataset.on && !event.target.required) unpick(event.target);
            else showPicks();
        }
        if (event.target.closest('[data-remove]')) {
            const radio = picks().find((p) => p.dataset.hour === event.target.closest('.job').dataset.hour);
            unpick(radio);
            // The mechanic's row may be hidden by what is ticked now, and hidden fields cannot take focus.
            (radio.closest('.board-row').hidden ? date : radio).focus();
        }
    });

    date.addEventListener('change', async () => {
        const wanted = date.value;
        if (!wanted || !date.checkValidity()) {
            // Times still loading for the date before this one are ignored, so nothing else would free the button.
            document.getElementById('board').removeAttribute('aria-busy');
            submit.disabled = false;
            return;
        }
        status.textContent = '';
        const board = document.getElementById('board');
        board.setAttribute('aria-busy', 'true');
        submit.disabled = true;
        const url = new URL(booking.action);
        url.searchParams.set('date', wanted);
        const before = picks();
        for (const pick of before) url.searchParams.set(pick.name, pick.value);
        try {
            const response = await fetch(url);
            if (!response.ok) throw new Error(response.status);
            const page = new DOMParser().parseFromString(await response.text(), 'text/html');
            if (date.value !== wanted) return;
            board.replaceWith(page.getElementById('board'));
            if (document.getElementById('needs')) filterBoard();
            const kept = picks().map((p) => p.name);
            const lost = before.filter((p) => !kept.includes(p.name)).map((p) => text.at.replace(':mechanic', p.dataset.who).replace(':time', p.closest('.slot').lastChild.textContent.trim()));
            if (lost.length) status.textContent = text.lost.replace(':list', lost.join(', '));
        } catch {
            if (date.value !== wanted) return;
            // The old board belongs to another date, so it must not stay selectable.
            board.replaceChildren();
            status.textContent = text.failed;
        }
        submit.disabled = false;
        showPicks();
    });

    booking.addEventListener('submit', (event) => {
        if (!picks().length) {
            event.preventDefault();
            status.textContent = text.none;
            status.scrollIntoView({ block: 'center' });
            return;
        }
        // A double click would send the booking twice, and the second would be refused as a clash.
        submit.disabled = true;
    });

    // On a slow connection, someone may tick or change the date before this script arrives.
    if (date.value !== date.defaultValue) date.dispatchEvent(new Event('change'));

    // Also runs when the browser's back button restores the page.
    window.addEventListener('pageshow', () => {
        submit.disabled = false;
        if (document.getElementById('needs')) filterBoard();
        showPicks();
    });
}

// The profile menu closes on a click elsewhere, when focus leaves it, and on Escape.
const menu = document.querySelector('.menu');
if (menu) {
    document.addEventListener('click', (event) => { if (!menu.contains(event.target)) menu.open = false; }, true);
    menu.addEventListener('focusout', (event) => { if (event.relatedTarget && !menu.contains(event.relatedTarget)) menu.open = false; });
    menu.addEventListener('keydown', (event) => {
        if (event.key !== 'Escape' || !menu.open) return;
        menu.open = false;
        menu.querySelector('summary').focus();
    });
}

// On a touch screen the whole date box opens the calendar. Some browsers open it only from the small icon.
document.addEventListener('click', (event) => {
    if (!event.target.matches?.('input[type=date]') || !matchMedia('(pointer: coarse)').matches) return;
    try {
        event.target.showPicker();
        // The icon must not see this tap as well: in Firefox it would close the calendar again.
        event.preventDefault();
        event.stopPropagation();
    } catch { /* An older browser still opens it from the icon. */ }
}, true);

// Admin: one shared dialog changes any appointment.
const dialog = document.getElementById('reschedule');
if (dialog) {
    const form = dialog.querySelector('form');
    const { appointment_date: date, mechanic_id: mechanic, time_slot: slot } = form.elements;
    let current;
    let latest = 0;

    const markTaken = async () => {
        const request = ++latest;
        const unmoved = date.value === current.date && mechanic.value === current.mechanic;
        let taken = [];
        if (date.value) {
            try {
                const response = await fetch(`/api/available-mechanics?date=${date.value}`, { headers: { Accept: 'application/json' } });
                const m = response.ok && (await response.json()).find((m) => m.id == mechanic.value);
                // On a day off, only a job already on that day may still change its time.
                if (m) taken = m.is_off && !unmoved ? [...slot.options].map((o) => o.value).filter(Boolean) : m.booked_slots;
            } catch { /* The server checks for clashes again when the form is saved. */ }
        }
        if (request !== latest) return;
        for (const option of slot.options) {
            const isTaken = taken.includes(option.value) && !(unmoved && option.value === current.slot);
            option.disabled = isTaken;
            if (option.value) option.textContent = option.value + (isTaken ? ' (taken)' : '');
        }
        if (slot.selectedOptions[0]?.disabled) slot.value = '';
    };

    document.addEventListener('click', (event) => {
        const button = event.target.closest('[data-reschedule]');
        if (button) {
            current = button.dataset;
            form.action = current.reschedule;
            document.getElementById('reschedule-title').textContent = `Move appointment for ${current.name}`;
            date.value = current.date;
            mechanic.value = current.mechanic;
            for (const option of slot.options) option.disabled = false;
            slot.value = current.slot;
            dialog.showModal();
            markTaken();
        }
    });
    date.addEventListener('change', markTaken);
    mechanic.addEventListener('change', markTaken);
}

// Admin: one shared dialog records the state of a job.
const job = document.getElementById('job');
document.addEventListener('click', (event) => {
    const button = event.target.closest('[data-job]');
    if (button) {
        const fields = job.querySelector('form').elements;
        job.querySelector('form').action = button.dataset.job;
        document.getElementById('job-title').textContent = `Update job for ${button.dataset.name}`;
        fields.status.value = button.dataset.status;
        fields.work_done.value = button.dataset.work;
        fields.work_done.dispatchEvent(new Event('input'));
        fields.price.value = button.dataset.price;
        job.showModal();
    }
    if (event.target.closest('[data-close]')) event.target.closest('dialog').close();
    if (event.target.closest('[data-print]')) print();
});

// Admin: the boxes for a new specialty show only when asked for.
const specialty = document.getElementById('specialty');
if (specialty) {
    const typed = document.getElementById('new_specialty');
    const toggle = () => {
        typed.required = specialty.value === 'new';
        document.getElementById('new-specialty').hidden = !typed.required;
        // A hidden box that is too short would block the form without saying why.
        for (const box of document.querySelectorAll('#new-specialty input')) box.disabled = !typed.required;
    };
    specialty.addEventListener('change', toggle);
    // Also runs when the browser's back button restores the page.
    window.addEventListener('pageshow', toggle);
    toggle();
}

// Admin: phone pictures are several megabytes, so crop to a small square before sending.
const photo = document.getElementById('photo');
photo?.addEventListener('change', async () => {
    const file = photo.files[0];
    if (!file) return;
    // Saving before it is small would send the big file, which the server refuses.
    const save = photo.form.querySelector('button.button');
    save.disabled = true;
    try {
        const picture = await createImageBitmap(file);
        const side = Math.min(picture.width, picture.height);
        const canvas = Object.assign(document.createElement('canvas'), { width: 240, height: 240 });
        const paint = canvas.getContext('2d');
        // JPEG has no transparency, so a cut-out picture would get a black background.
        paint.fillStyle = '#fff';
        paint.fillRect(0, 0, 240, 240);
        paint.drawImage(picture, (picture.width - side) / 2, (picture.height - side) / 2, side, side, 0, 0, 240, 240);
        const small = await new Promise((done) => canvas.toBlob(done, 'image/jpeg', .85));
        const files = new DataTransfer();
        files.items.add(new File([small], 'photo.jpg', { type: 'image/jpeg' }));
        photo.files = files.files;
    } catch { /* Not a picture this browser can read. The server checks it and says so. */ }
    save.disabled = false;
});

document.addEventListener('submit', (event) => {
    const form = event.target;
    // The second half of a double click would act on something already deleted.
    if (form.dataset.sent) return event.preventDefault();
    if (form.dataset.confirm && !confirm(form.dataset.confirm)) return event.preventDefault();
    if (form.method === 'post' && !event.defaultPrevented) {
        form.dataset.sent = '1';
        setTimeout(() => delete form.dataset.sent, 5000);
    }
});
window.addEventListener('pageshow', () => {
    for (const form of document.forms) delete form.dataset.sent;
});

// The browser stops typing at the limit without a word, so say how much room is left.
for (const area of document.querySelectorAll('textarea[maxlength]')) {
    const left = Object.assign(document.createElement('p'), { className: 'hint left' });
    const count = () => { left.textContent = `${area.maxLength - area.value.length} characters left`; };
    area.after(left);
    area.addEventListener('input', count);
    count();
}

// An eye button on every password field shows what was typed.
for (const input of document.querySelectorAll('input[type=password]')) {
    const wrap = Object.assign(document.createElement('div'), { className: 'password' });
    const eye = Object.assign(document.createElement('button'), { type: 'button', className: 'eye', title: 'Show password' });
    eye.innerHTML = '<svg viewBox="0 0 24 24" width="24" height="24" aria-hidden="true"><path d="M2 12s3.6-6.5 10-6.5S22 12 22 12s-3.6 6.5-10 6.5S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/><path class="slash" d="M4 20 20 4"/></svg>';
    eye.setAttribute('aria-label', 'Show password');
    const show = (on) => {
        input.type = on ? 'text' : 'password';
        eye.setAttribute('aria-pressed', on);
        eye.title = on ? 'Hide password' : 'Show password';
    };
    show(false);
    input.replaceWith(wrap);
    wrap.append(input, eye);
    eye.addEventListener('click', () => show(input.type === 'password'));
    // Hidden again before sending, so the browser does not remember it as ordinary text.
    input.form?.addEventListener('submit', () => show(false));
}
