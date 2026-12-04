function showRequestError(message) {
    const error = document.getElementById('request-error');
    if (!error) return;
    error.textContent = message;
    error.classList.remove('d-none');
    error.focus();
}

function showOrganizationSearchError(event) {
    if (event.detail.target?.id !== 'org-results') return false;
    document.getElementById('org-results').replaceChildren();
    document.getElementById('search-error').classList.remove('d-none');
    return true;
}

function updateEventLocations(form) {
    const eventSelect = form.querySelector('[name="special_event_id"]');
    const locationSelect = form.querySelector('[name="location_id"]');
    const status = form.querySelector('[data-event-location-status]');
    if (!eventSelect || !locationSelect || !status) return;

    const ids = eventSelect.selectedOptions[0]?.dataset.locationIds?.split(',').filter(Boolean) ?? [];
    let available = 0;
    for (const option of locationSelect.options) {
        if (!option.value) continue;
        const historic = eventSelect.value === form.dataset.existingEvent && option.value === form.dataset.existingLocation;
        const allowed = ids.length === 0 || ids.includes(option.value) || historic;
        option.hidden = !allowed;
        option.disabled = !allowed;
        if (allowed) available++;
        if (!allowed && option.selected) locationSelect.value = '';
    }
    const assignedLocation = ids.length === 1
        ? Array.from(locationSelect.options).find(option => option.value === ids[0] && !option.disabled)
        : null;
    if (assignedLocation && !locationSelect.value) locationSelect.value = assignedLocation.value;

    const historicalLocation = eventSelect.value === form.dataset.existingEvent
        && locationSelect.value === form.dataset.existingLocation
        && !ids.includes(locationSelect.value);
    status.textContent = ids.length
        ? (historicalLocation ? 'This entry keeps its original location.'
            : assignedLocation ? "This event's location is selected automatically."
                : available ? 'Only locations assigned to this event can be selected.'
                    : 'No assigned locations are available. Contact an administrator or choose another event.')
        : '';
}

function updateEventLocationChoices(form) {
    const organization = form.querySelector('[name="organization_id"]');
    const mode = form.querySelector('[name="location_mode"]:checked')?.value;
    const choices = form.querySelectorAll('[data-location-choice]');
    const status = form.querySelector('[data-location-choices-status]');
    let available = 0;
    choices.forEach(choice => {
        const matches = !organization || choice.dataset.org === organization.value;
        choice.hidden = !matches;
        const checkbox = choice.querySelector('input');
        checkbox.disabled = !matches || mode !== 'selected';
        if (matches) available++;
    });
    status.textContent = organization && !organization.value
        ? 'Choose an organization to see its locations.'
        : (!available && choices.length ? 'No locations are available for this organization.' : '');
}

function updateVolunteerContext(form, initialize = false) {
    const eventSelect = form.querySelector('[name="special_event_id"]');
    const location = form.querySelector('[name="location_id"]');
    const date = form.querySelector('[name="volunteered_at"]');
    const summary = form.querySelector('[data-context-summary]');
    const fields = form.querySelector('[data-context-fields]');
    const toggle = form.querySelector('[data-context-toggle]');
    if (!eventSelect || !location || !date || !summary || !fields || !toggle) return;

    const eventOption = eventSelect.selectedOptions[0];
    summary.hidden = !eventSelect.value;
    if (!eventSelect.value) {
        fields.hidden = false;
        return;
    }

    form.querySelector('[data-context-event]').textContent = eventOption.dataset.eventName;
    const locationName = location.value ? location.selectedOptions[0].textContent.trim() : 'No location';
    const formattedDate = date.value
        ? new Intl.DateTimeFormat(undefined, { dateStyle: 'medium', timeZone: 'UTC' }).format(new Date(`${date.value}T00:00:00Z`))
        : 'Choose a date';
    form.querySelector('[data-context-detail]').textContent = `${locationName} · ${formattedDate}`;
    form.querySelector('[data-context-date-status]').textContent = date.value > date.max
        ? 'Choose today or an earlier date; future dates cannot be submitted.'
        : '';
    if (initialize) {
        fields.hidden = form.dataset.hasErrors !== 'true' && location.checkValidity() && date.checkValidity();
    }
    toggle.textContent = fields.hidden ? 'Change' : 'Done';
    toggle.setAttribute('aria-expanded', String(!fields.hidden));
}

function initializeForms() {
    initializePickers();
    initializeHoursTotal();
    initializeDateShortcuts();
    document.querySelectorAll('[data-anon-token]').forEach(input => {
        if (input.value) return;
        try {
            const key = 'voluntrack.anon_token';
            let token = localStorage.getItem(key);
            if (!token || !/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i.test(token)) {
                const bytes = crypto.getRandomValues(new Uint8Array(16));
                bytes[6] = (bytes[6] & 15) | 64;
                bytes[8] = (bytes[8] & 63) | 128;
                const hex = Array.from(bytes, byte => byte.toString(16).padStart(2, '0')).join('');
                token = `${hex.slice(0, 8)}-${hex.slice(8, 12)}-${hex.slice(12, 16)}-${hex.slice(16, 20)}-${hex.slice(20)}`;
                localStorage.setItem(key, token);
            }
            input.value = token;
        } catch (error) {
            const notice = document.createElement('p');
            notice.className = 'form-text';
            notice.setAttribute('role', 'status');
            notice.textContent = 'This browser cannot remember anonymous contributions across visits. You can still submit hours without an account.';
            input.after(notice);
        }
    });
    document.querySelectorAll('[data-remember-location][data-restore-location="true"]').forEach(select => {
        select.dataset.restoreLocation = 'false';
        try {
            const previous = localStorage.getItem(`voluntrack.location.${select.dataset.rememberLocation}`);
            if (!select.value && previous && Array.from(select.options).some(option => option.value === previous)) {
                select.value = previous;
            }
        } catch (error) {
            document.querySelector('[data-location-status]').textContent = 'Your location cannot be remembered in this browser.';
        }
    });
    document.querySelectorAll('[data-event-locations]').forEach(updateEventLocations);
    document.querySelectorAll('[data-volunteer-context]').forEach(form => updateVolunteerContext(form, true));
    document.querySelectorAll('[data-event-location-choices]').forEach(updateEventLocationChoices);
    const summary = document.querySelector('[data-validation-summary]');
    if (summary) summary.focus();
}

document.addEventListener('change', event => {
    const eventForm = event.target.closest('[data-event-locations]');
    const volunteerForm = event.target.closest('[data-volunteer-context]');
    const groupTotalForm = event.target.closest('[data-group-total]');
    if (groupTotalForm && event.target.matches('[name="special_event_id"]') && event.target.value) {
        const selected = event.target.selectedOptions[0];
        const location = groupTotalForm.querySelector('[name="location_id"]');
        const ids = selected.dataset.locationIds.split(',').filter(Boolean);
        groupTotalForm.querySelector('[name="volunteered_at"]').value = selected.dataset.eventDate;
        location.value = ids.length === 1 && Array.from(location.options).some(option => option.value === ids[0]) ? ids[0] : '';
    }
    if (volunteerForm && event.target.matches('[name="special_event_id"]') && event.target.value) {
        volunteerForm.querySelector('[name="volunteered_at"]').value = event.target.selectedOptions[0].dataset.eventDate;
    }
    if (eventForm && event.target.matches('[name="special_event_id"]')) updateEventLocations(eventForm);
    if (volunteerForm && event.target.matches('[name="special_event_id"], [name="location_id"], [name="volunteered_at"]')) {
        updateVolunteerContext(volunteerForm);
    }
    const choicesForm = event.target.closest('[data-event-location-choices]');
    if (choicesForm && event.target.matches('[name="organization_id"], [name="location_mode"]')) updateEventLocationChoices(choicesForm);

    const select = event.target.closest('[data-remember-location]');
    if (!select) return;
    try {
        if (select.value) localStorage.setItem(`voluntrack.location.${select.dataset.rememberLocation}`, select.value);
        else localStorage.removeItem(`voluntrack.location.${select.dataset.rememberLocation}`);
    } catch (error) {
        document.querySelector('[data-location-status]').textContent = 'Your location cannot be remembered in this browser.';
    }
});

document.addEventListener('input', event => {
    const input = event.target;
    if (input.id !== 'org-search' || !input.form?.matches('[data-organization-search]')) return;
    if (window.htmx) window.htmx.trigger(input.form, 'htmx:abort');
    document.getElementById('org-results').replaceChildren();
    document.getElementById('search-error').classList.add('d-none');
});

document.addEventListener('toggle', async event => {
    const details = event.target;
    if (!details.matches('[data-qr-source]') || !details.open || details.dataset.qrReady) return;
    const status = details.querySelector('[data-qr-status]');
    status.textContent = 'Preparing QR code...';
    try {
        const { default: qrcode } = await import('qrcode-generator');
        const qr = qrcode(0, 'M');
        qr.addData(new URL(document.getElementById(details.dataset.qrSource).value).href);
        qr.make();
        details.querySelector('[data-qr-image]').innerHTML = qr.createSvgTag({ cellSize: 4, margin: 16 });
        details.dataset.qrReady = 'true';
        status.textContent = '';
    } catch (error) {
        status.textContent = 'The QR code could not be generated. Please share the link above instead.';
    }
}, true);

document.addEventListener('click', async event => {
    const calculate = event.target.closest('[data-calculate-group-total]');
    if (calculate) {
        const form = calculate.closest('[data-group-total]');
        const participants = form.querySelector('[name="participant_count"]');
        const perPerson = form.querySelector('#hours-per-participant');
        const total = form.querySelector('[name="hours"]');
        const status = form.querySelector('[data-calculation-status]');
        const hours = Number(perPerson.value);
        if (!/^\d+$/.test(participants.value) || !participants.checkValidity() || !perPerson.value || !Number.isFinite(hours) || hours <= 0 || hours > 24) {
            status.textContent = 'Enter a valid participant count and between 0 and 24 hours per participant.';
            return;
        }
        const calculated = Math.round(Number(participants.value) * hours * 100) / 100;
        if (calculated < Number(total.min) || calculated > Number(total.max)) {
            status.textContent = `The calculated total must be between ${total.min} and ${total.max} volunteer-hours.`;
            return;
        }
        total.value = calculated.toFixed(2);
        status.textContent = `Total volunteer-hours set to ${total.value}. You can still change it.`;
        return;
    }
    const contextToggle = event.target.closest('[data-context-toggle]');
    if (contextToggle) {
        const form = contextToggle.closest('[data-volunteer-context]');
        const fields = form.querySelector('[data-context-fields]');
        if (!fields.hidden) {
            const invalid = fields.querySelector(':invalid');
            if (invalid) {
                invalid.reportValidity();
                return;
            }
        }
        fields.hidden = !fields.hidden;
        updateVolunteerContext(form);
        if (!fields.hidden) form.querySelector('[name="special_event_id"]').focus();
        return;
    }
    const addRow = event.target.closest('[data-add-group-row]');
    if (addRow) {
        const form = addRow.closest('[data-group-form]');
        const rows = form.querySelector('[data-group-rows]');
        if (rows.querySelectorAll('[data-group-row]').length >= 50) {
            showRequestError('You can add up to 50 contributions at a time.');
            return;
        }
        const indices = Array.from(rows.querySelectorAll('[name$="[name]"]'), input => Number(input.name.match(/\[(\d+)\]/)?.[1] ?? -1));
        const next = Math.max(-1, ...indices) + 1;
        const template = form.querySelector('[data-group-template]').innerHTML.replaceAll('__INDEX__', String(next));
        rows.insertAdjacentHTML('beforeend', template);
        rows.lastElementChild.querySelector('input').focus();
        return;
    }
    const removeRow = event.target.closest('[data-remove-group-row]');
    if (removeRow) {
        const rows = removeRow.closest('[data-group-rows]');
        if (rows.querySelectorAll('[data-group-row]').length === 1) {
            showRequestError('Keep at least one contribution in the group.');
            return;
        }
        removeRow.closest('[data-group-row]').remove();
        rows.closest('[data-group-form]').querySelector('[data-add-group-row]').focus();
        return;
    }
    const button = event.target.closest('[data-copy-target]');
    if (!button) return;
    const input = document.getElementById(button.dataset.copyTarget);
    const status = button.closest('.share-panel').querySelector('[data-copy-status]');
    try {
        await navigator.clipboard.writeText(input.value);
        status.textContent = 'Link copied. Ready to share with your community.';
    } catch (error) {
        input.focus();
        input.select();
        status.textContent = "Automatic copying is unavailable. The link is selected; use your browser's Copy action.";
    }
});

document.addEventListener('htmx:configRequest', event => {
    event.detail.headers['X-CSRF-TOKEN'] = document.querySelector('meta[name="csrf-token"]').content;
});

document.addEventListener('htmx:beforeRequest', event => {
    if (event.detail.target?.id === 'org-results') {
        document.getElementById('search-error').classList.add('d-none');
        if ([...document.getElementById('org-search').value.trim()].length < 2) {
            event.preventDefault();
            document.getElementById('org-results').replaceChildren();
        }
    }
    const error = document.getElementById('request-error');
    if (error) error.classList.add('d-none');
});

document.addEventListener('htmx:afterSwap', event => {
    initializeForms();
    if (event.detail.target.id === 'form-container') {
        const confirmation = event.detail.target.querySelector('h2');
        if (confirmation && !event.detail.target.querySelector('form')) {
            confirmation.tabIndex = -1;
            confirmation.focus();
        }
    }
});

document.addEventListener('htmx:responseError', event => {
    if (showOrganizationSearchError(event)) return;
    let message = 'Your request could not be completed. Please try again.';
    if (event.detail.xhr.status === 422) {
        try {
            const response = JSON.parse(event.detail.xhr.responseText);
            message = Object.values(response.errors ?? {}).flat().join(' ') || message;
        } catch (error) {
            message = 'Please check your values and try again. Hours must be between 0.01 and 24.';
        }
    } else if ([401, 419].includes(event.detail.xhr.status)) {
        message = 'Your session has expired. Reload the page and sign in again before retrying.';
    } else if (event.detail.xhr.status === 409) {
        message = 'The organization workspace changed. Reload the page before continuing.';
    } else if (event.detail.xhr.status === 403) {
        message = 'You do not have permission to make this change.';
    }
    showRequestError(message);
});
document.addEventListener('htmx:sendError', event => {
    if (showOrganizationSearchError(event)) return;
    showRequestError('Connection lost. Your change was not confirmed. Check your connection before trying again.');
});
document.addEventListener('DOMContentLoaded', initializeForms);

/* Bottom-sheet pickers for long choice lists on the volunteer form.
   The native <select> stays in the form (it submits, and works without JS);
   the sheet only changes its value and dispatches a change event. */
function initializePickers() {
    const bootstrapSheet = window.bootstrap?.Offcanvas;
    document.querySelectorAll('select[data-sheet]:not([data-picker-ready])').forEach(select => {
        select.dataset.pickerReady = 'true';
        select.classList.add('visually-hidden');
        select.tabIndex = -1;

        const id = select.id;
        const sheetId = `${id}-sheet`;
        const title = select.dataset.sheet;
        const trigger = document.createElement('button');
        trigger.type = 'button';
        trigger.className = 'form-select picker-trigger';
        trigger.id = `${id}-trigger`;
        trigger.setAttribute('aria-haspopup', 'dialog');
        trigger.setAttribute('aria-controls', sheetId);
        const label = document.querySelector(`label[for="${id}"]`);
        if (label) {
            label.htmlFor = trigger.id;
            label.id ||= `${id}-label`;
            trigger.setAttribute('aria-labelledby', `${label.id} ${trigger.id}`);
        }
        select.after(trigger);

        const sheet = document.createElement('div');
        sheet.className = 'offcanvas offcanvas-bottom picker-sheet';
        sheet.id = sheetId;
        sheet.tabIndex = -1;
        sheet.setAttribute('aria-labelledby', `${sheetId}-title`);
        sheet.innerHTML = `
            <div class="offcanvas-header">
                <h2 class="h5 mb-0" id="${sheetId}-title">${title}</h2>
                <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Close"></button>
            </div>
            <div class="offcanvas-body pt-0"></div>`;
        trigger.after(sheet);
        const list = document.createElement('div');
        list.className = 'picker-options';
        list.setAttribute('role', 'listbox');
        list.setAttribute('aria-labelledby', `${sheetId}-title`);
        sheet.querySelector('.offcanvas-body').append(list);

        const render = () => {
            list.replaceChildren();
            let group = null;
            Array.from(select.children).forEach(child => {
                if (child.tagName === 'OPTGROUP') {
                    const heading = document.createElement('div');
                    heading.className = 'picker-group';
                    heading.textContent = child.label;
                    list.append(heading);
                    Array.from(child.children).forEach(option => list.append(optionButton(option)));
                } else if (child.tagName === 'OPTION') {
                    list.append(optionButton(child));
                }
            });
        };
        const optionButton = option => {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'picker-option';
            button.setAttribute('role', 'option');
            const selected = option.value === select.value;
            button.setAttribute('aria-selected', String(selected));
            const label = document.createElement('span');
            label.textContent = option.textContent.trim();
            button.append(label);
            if (selected) {
                const check = document.createElement('span');
                check.className = 'picker-check';
                check.setAttribute('aria-hidden', 'true');
                check.textContent = '\u2713';
                button.append(check);
            }
            button.addEventListener('click', () => {
                select.value = option.value;
                select.dispatchEvent(new Event('change', { bubbles: true }));
                updateTrigger();
                if (bootstrapSheet) bootstrapSheet.getOrCreateInstance(sheet).hide();
                trigger.focus();
            });
            return button;
        };
        const updateTrigger = () => {
            const option = select.selectedOptions[0];
            trigger.textContent = option?.textContent.trim() || `Choose ${title.toLowerCase()}`;
            trigger.classList.toggle('picker-trigger--empty', !select.value);
        };
        trigger.addEventListener('click', () => {
            if (!bootstrapSheet) { select.classList.remove('visually-hidden'); select.tabIndex = 0; select.focus(); return; }
            render();
            bootstrapSheet.getOrCreateInstance(sheet).show();
        });
        select.addEventListener('change', updateTrigger);
        updateTrigger();
    });
}

function initializeHoursTotal() {
    document.querySelectorAll('[data-hours-total-for]').forEach(output => {
        const form = output.closest('form');
        const hours = form?.querySelector('[name="duration_hours"]');
        const minutes = form?.querySelector('[name="duration_minutes"]');
        if (!hours || !minutes || hours.dataset.totalReady) return;
        hours.dataset.totalReady = 'true';
        const update = () => {
            const h = parseInt(hours.value || '0', 10);
            const m = parseInt(minutes.value || '0', 10);
            const total = (Number.isFinite(h) ? h : 0) * 60 + (Number.isFinite(m) ? m : 0);
            output.textContent = total > 0
                ? `Total: ${Math.floor(total / 60)} h ${total % 60} min`
                : '';
        };
        hours.addEventListener('input', update);
        minutes.addEventListener('input', update);
        update();
    });
}

function initializeDateShortcuts() {
    document.querySelectorAll('[data-date-shortcuts]').forEach(group => {
        const form = group.closest('form');
        const date = form?.querySelector('input[name="volunteered_at"]');
        if (!date || group.dataset.ready) return;
        group.dataset.ready = 'true';
        group.hidden = false;
        group.querySelectorAll('[data-set-date]').forEach(button => {
            button.addEventListener('click', () => {
                const day = new Date();
                if (button.dataset.setDate === 'yesterday') day.setDate(day.getDate() - 1);
                const iso = [day.getFullYear(), String(day.getMonth() + 1).padStart(2, '0'), String(day.getDate()).padStart(2, '0')].join('-');
                date.value = iso;
                date.dispatchEvent(new Event('change', { bubbles: true }));
                group.querySelectorAll('[data-set-date]').forEach(other => other.setAttribute('aria-pressed', String(other === button)));
            });
        });
    });
}
