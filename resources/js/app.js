// Dit bestand geeft het formulier en de routepagina gedrag in de browser. Laravel blijft de invoer aan
// de serverkant controleren.
import { initializeParcelScanner } from './scanner';

const csrf = document.querySelector('meta[name="csrf-token"]')?.content;

// Na een adreszoekactie bewaar ik het gekozen resultaat. Bij een nieuw getypte postcode of nieuw
// huisnummer moet de gebruiker opnieuw kiezen.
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
    const lookupAddress = async (selectExact = false) => {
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

            if (selectExact && data.addresses.length === 1) {
                const [address] = data.addresses;
                token.value = address.token;
                status.textContent = `Bevestigd adres ${address.label}`;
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
        } catch {
            if (!request.signal.aborted) {
                status.textContent = 'Adrescontrole is tijdelijk niet beschikbaar.';
            }
        } finally {
            if (pending === request) {
                pending = undefined;
                search.disabled = false;
            }
        }
    };
    search.addEventListener('click', () => lookupAddress());

    if (section.dataset.addressFields !== 'sender') {
        continue;
    }
    const form = section.closest('[data-registration]');
    const companySelect = form.querySelector('[data-sender-company]');
    const otherCompany = form.querySelector('[data-other-company]');
    const senderName = form.elements.namedItem('sender_name');
    let profile = companySelect.selectedOptions[0].dataset;
    const showOtherCompany = () => {
        const custom = companySelect.value === 'anders';
        otherCompany.hidden = !custom;
        otherCompany.querySelector('input').required = custom;
    };
    const normalizePostcode = (value) => value.replace(/\s/g, '').toUpperCase();
    companySelect.addEventListener('change', () => {
        const selected = companySelect.selectedOptions[0].dataset;
        showOtherCompany();

        if (selected.postcode) {
            senderName.value = selected.contact;
            postcode.value = selected.postcode;
            house.value = selected.houseNumber;
            void lookupAddress(true);
        } else if (profile.postcode) {
            if (senderName.value === profile.contact) {
                senderName.value = senderName.dataset.defaultName;
            }
            if (normalizePostcode(postcode.value) === normalizePostcode(profile.postcode) && house.value === profile.houseNumber) {
                postcode.value = '';
                house.value = '';
                clearAddress();
            }
        }
        profile = selected;
    });
    showOtherCompany();
}

// Hier vul ik bekende bedrijven in en laat ik meteen zien of de maten bij een brievenbuspakket passen.
for (const form of document.querySelectorAll('[data-registration]')) {
    const output = form.querySelector('[data-letterbox-result]');
    const dimensions = [...form.querySelectorAll('[data-letterbox-dimension]')];
    const weight = form.elements.namedItem('weight_grams');
    const measurements = [...dimensions, weight];
    const limits = output.dataset.dimensions.split(',').map(Number);
    const updateLetterbox = () => {
        if (measurements.some((input) => !input.validity.valid || input.value === '')) {
            output.value = 'Vul het gewicht en de afmetingen in.';
            return;
        }

        const sizes = dimensions.map((input) => input.valueAsNumber).sort((a, b) => a - b);
        const fits = weight.valueAsNumber <= Number(output.dataset.weight)
            && sizes.every((size, index) => size <= limits[index]);
        output.value = fits ? 'Ja' : 'Nee';
    };
    for (const measurement of measurements) {
        measurement.addEventListener('input', updateLetterbox);
    }
    updateLetterbox();

    form.addEventListener('submit', (event) => {
        const missing = Array.from(form.querySelectorAll('[data-address-token]')).find((field) => !field.value);
        if (missing) {
            event.preventDefault();
            const section = missing.closest('[data-address-fields]');
            const search = section.querySelector('[data-find-address]');
            if (!search.disabled) {
                section.querySelector('[data-address-status]').textContent = 'Zoek en bevestig dit adres.';
                search.focus();
            }
        }
    });
}

document.querySelectorAll('[data-scanner]').forEach(initializeParcelScanner);

// De gekozen afleverwijze bepaalt of ik een extra veld voor de buren of een andere locatie toon.
for (const form of document.querySelectorAll('[data-process]')) {
    const outcome = form.querySelector('[data-delivery-outcome]');
    if (!outcome) {
        continue;
    }

    const update = () => {
        for (const field of form.querySelectorAll('[data-outcome-details]')) {
            field.hidden = field.dataset.outcomeDetails !== outcome.value;
            field.querySelector('input').required = !field.hidden;
        }
    };
    outcome.addEventListener('change', update);
    update();
}

// De handtekening wordt op een canvas getekend en als afbeelding bij het afleverformulier gezet.
for (const field of document.querySelectorAll('[data-signature]')) {
    const canvas = field.querySelector('canvas');
    const input = field.querySelector('input[name="signature"]');
    const status = field.querySelector('[data-signature-status]');
    const context = canvas.getContext('2d');
    let activePointer = null;
    let hasStroke = false;

    context.lineWidth = 3;
    context.lineCap = 'round';
    context.lineJoin = 'round';
    context.strokeStyle = '#203042';

    if (input.value) {
        const previous = new Image();
        previous.onload = () => {
            if (input.value === previous.src && activePointer === null) {
                context.drawImage(previous, 0, 0);
                status.textContent = 'Handtekening vastgelegd.';
            }
        };
        previous.src = input.value;
    }

    const position = (event) => {
        const bounds = canvas.getBoundingClientRect();
        return [
            (event.clientX - bounds.left) * canvas.width / bounds.width,
            (event.clientY - bounds.top) * canvas.height / bounds.height,
        ];
    };

    canvas.addEventListener('pointerdown', (event) => {
        if (activePointer !== null || event.button !== 0) {
            return;
        }
        activePointer = event.pointerId;
        hasStroke = false;
        canvas.setPointerCapture(activePointer);
        context.beginPath();
        context.moveTo(...position(event));
    });

    canvas.addEventListener('pointermove', (event) => {
        if (event.pointerId === activePointer) {
            context.lineTo(...position(event));
            context.stroke();
            hasStroke = true;
        }
    });

    const finishStroke = (event) => {
        if (event.pointerId !== activePointer) {
            return;
        }
        activePointer = null;
        if (hasStroke) {
            input.value = canvas.toDataURL('image/png');
            status.textContent = 'Handtekening vastgelegd.';
        }
    };
    canvas.addEventListener('pointerup', finishStroke);
    canvas.addEventListener('pointercancel', finishStroke);

    field.querySelector('[data-signature-clear]').addEventListener('click', () => {
        context.clearRect(0, 0, canvas.width, canvas.height);
        input.value = '';
        status.textContent = 'Handtekening gewist.';
    });

    field.closest('form').addEventListener('submit', (event) => {
        if (field.hasAttribute('data-signature-required') && !input.value) {
            event.preventDefault();
            status.textContent = 'Teken een handtekening om de aflevering te bevestigen.';
            canvas.focus();
        }
    });
}

// Het rayonveld is alleen nodig als Beheer de rol Koerier kiest.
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

document.querySelector('[data-ndw-auto-refresh]')?.requestSubmit();

// Zolang de import draait vraag ik de status bij Laravel op. Als de import klaar is, laad ik de actuele
// lijst.
const ndwRefreshStatus = document.querySelector('[data-ndw-refresh-status]');
if (ndwRefreshStatus) {
    const refreshButton = document.querySelector('[data-ndw-refresh-button]');
    let routeEdited = false;
    for (const form of document.querySelectorAll('[data-route-filter]')) {
        form.addEventListener('input', () => { routeEdited = true; });
    }

    const checkRefresh = async () => {
        try {
            const response = await fetch(ndwRefreshStatus.dataset.ndwRefreshStatus, {
                headers: { Accept: 'application/json' },
                cache: 'no-store',
            });
            if (!response.ok) {
                throw new Error('NDW-status kon niet worden opgehaald');
            }

            const { status } = await response.json();
            if (status === 'running') {
                window.setTimeout(checkRefresh, 5000);
                return;
            }
            if (!routeEdited) {
                window.location.reload();
                return;
            }
            ndwRefreshStatus.textContent = status === 'ready'
                ? 'NDW is bijgewerkt. Toon je route om de nieuwste meldingen te zien.'
                : 'De NDW-verversing kon niet worden bevestigd.';
        } catch {
            ndwRefreshStatus.textContent = 'De status van de NDW-verversing kon niet worden opgehaald.';
        }
        refreshButton.disabled = false;
    };

    window.setTimeout(checkRefresh, 5000);
}
