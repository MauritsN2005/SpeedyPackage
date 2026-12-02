import { initializeParcelScanner } from './scanner';

const csrf = document.querySelector('meta[name="csrf-token"]')?.content;

for (const section of document.querySelectorAll('[data-address-fields]')) {
    const postcode = section.querySelector('[data-postcode]');
    const house = section.querySelector('[data-house]');
    const token = section.querySelector('[data-address-token]');
    const choices = section.querySelector('[data-address-choices]');
    const status = section.querySelector('[data-address-status]');
    const search = section.querySelector('[data-find-address]');
    let pending;

    const clearAddress = () => {
        pending?.abort();
        pending = undefined;
        token.value = '';
        choices.replaceChildren();
        status.textContent = '';
        search.disabled = false;
    };

    postcode.addEventListener('input', clearAddress);
    house.addEventListener('input', clearAddress);
    search.addEventListener('click', async () => {
        clearAddress();
        if (!postcode.reportValidity() || !house.reportValidity()) {
            return;
        }

        const request = new AbortController();
        pending = request;
        search.disabled = true;
        status.textContent = 'Adres opzoeken…';

        try {
            const response = await fetch(section.dataset.endpoint, {
                method: 'POST',
                credentials: 'same-origin',
                signal: request.signal,
                headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
                body: JSON.stringify({ postcode: postcode.value, house_number: house.value }),
            });
            const data = await response.json();
            if (request.signal.aborted) return;
            if (!response.ok) {
                status.textContent = Object.values(data.errors ?? {}).flat()[0] ?? 'Adrescontrole is niet beschikbaar.';
                return;
            }

            if (data.addresses.length === 0) {
                status.textContent = 'Geen exact adres gevonden. Controleer postcode, huisnummer en toevoeging.';
                return;
            }

            status.textContent = 'Bevestig het juiste adres.';
            for (const address of data.addresses) {
                const label = document.createElement('label');
                const option = document.createElement('input');
                option.type = 'radio';
                option.name = token.name + '_keuze';
                option.addEventListener('change', () => {
                    token.value = address.token;
                    status.textContent = 'Adres gekozen.';
                });
                label.append(option, address.label);
                choices.append(label);
            }
        } catch (error) {
            if (error.name !== 'AbortError') {
                status.textContent = 'Adrescontrole is tijdelijk niet beschikbaar.';
            }
        } finally {
            if (pending === request) {
                pending = undefined;
                search.disabled = false;
            }
        }
    });
}

for (const form of document.querySelectorAll('[data-registration]')) {
    form.addEventListener('submit', (event) => {
        const missing = Array.from(form.querySelectorAll('[data-address-token]')).find((field) => !field.value);
        if (missing) {
            event.preventDefault();
            const section = missing.closest('[data-address-fields]');
            section.querySelector('[data-address-status]').textContent = 'Zoek en bevestig dit adres.';
            section.querySelector('[data-find-address]').focus();
        }
    });
}

document.querySelectorAll('[data-scanner]').forEach(initializeParcelScanner);

for (const form of document.querySelectorAll('[data-process]')) {
    const outcome = form.querySelector('[data-delivery-outcome]');
    const neighbours = form.querySelector('[data-neighbour-details]');
    if (outcome && neighbours) {
        const update = () => {
            neighbours.hidden = outcome.value !== 'buren';
            neighbours.querySelector('input').required = !neighbours.hidden;
        };
        outcome.addEventListener('change', update);
        update();
    }
}

for (const form of document.querySelectorAll('[data-account-settings]')) {
    const role = form.querySelector('[data-account-role]');
    const region = form.querySelector('[data-account-region]');
    const update = () => {
        region.hidden = role.value !== 'courier';
        region.querySelector('select').required = !region.hidden;
    };
    role.addEventListener('change', update);
    update();
}
