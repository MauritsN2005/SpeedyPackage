// Deze scanner leest een QR uit de camera of uit een foto. Het formulier verstuurt het resultaat pas na
// bevestiging.
import jsQR from 'jsqr';

let stopActiveCamera;

export function initializeParcelScanner(scanner) {
    const form = scanner.closest('form');
    const value = scanner.querySelector('[data-scan-value]');
    const start = scanner.querySelector('[data-start-camera]');
    const stop = scanner.querySelector('[data-stop-camera]');
    const openPhoto = scanner.querySelector('[data-open-photo]');
    const photo = scanner.querySelector('[data-scan-photo]');
    const video = scanner.querySelector('[data-camera]');
    const status = scanner.querySelector('[data-camera-status]');
    const canvas = document.createElement('canvas');
    const context = canvas.getContext('2d', { willReadFrequently: true });
    let cameraRequest;
    let photoRequest;
    let stream;
    let frame;
    let lastRead = 0;

    // Ik geef de cameratoegang vrij als de scanner stopt, zodat de telefoon de camera weer kan
    // gebruiken.
    function stopCamera() {
        if (stopActiveCamera === stopCamera) stopActiveCamera = undefined;
        if (cameraRequest) status.textContent = '';
        cameraRequest = undefined;
        cancelAnimationFrame(frame);
        stream?.getTracks().forEach((track) => track.stop());
        stream = undefined;
        video.srcObject = null;
        video.hidden = true;
        start.disabled = false;
        start.hidden = false;
        stop.hidden = true;
    }

    // Door een oude aanvraag ongeldig te maken voorkom ik dat een late camerafoto het nieuwe resultaat
    // overschrijft.
    function cancelScan() {
        photoRequest = undefined;
        stopCamera();
    }

    // Ik verklein grote beelden voordat jsQR ze uitleest. Dat houdt het scannen lichter voor de
    // telefoon.
    function readCode(source, width, height, limit) {
        if (!context || !width || !height) return;

        const scale = Math.min(1, limit / Math.max(width, height));
        canvas.width = Math.max(1, Math.round(width * scale));
        canvas.height = Math.max(1, Math.round(height * scale));
        context.drawImage(source, 0, 0, canvas.width, canvas.height);
        const pixels = context.getImageData(0, 0, canvas.width, canvas.height);

        return jsQR(pixels.data, pixels.width, pixels.height, { inversionAttempts: 'dontInvert' })?.data;
    }

    // Na een goede scan zet ik de code in het formulier en verplaats ik de focus naar de verzendknop.
    function showCode(code) {
        value.value = code;
        status.textContent = 'QR-code gelezen.';
        form?.querySelector('button[type="submit"]')?.focus();
    }

    // Ik lees ongeveer om de 160 milliseconden een beeld uit, zodat iedere cameraframe uitlezen niet
    // nodig is.
    function readFrame(time) {
        if (!stream) return;

        if (video.readyState >= HTMLMediaElement.HAVE_CURRENT_DATA && time - lastRead >= 160) {
            lastRead = time;
            const code = readCode(video, video.videoWidth, video.videoHeight, 960);
            if (code) {
                stopCamera();
                showCode(code);
                return;
            }
        }
        frame = requestAnimationFrame(readFrame);
    }

    // Een nieuwe scan sluit een andere actieve scanner voordat deze de camera opent.
    start.addEventListener('click', async () => {
        cancelScan();
        if (!context || !navigator.mediaDevices?.getUserMedia) {
            status.textContent = 'De livecamera is hier niet beschikbaar. Scan een foto of vul de Track & Trace-code in.';
            return;
        }

        stopActiveCamera?.();
        stopActiveCamera = stopCamera;
        const request = Symbol();
        cameraRequest = request;
        start.disabled = true;
        stop.hidden = false;
        status.textContent = 'Camera openen…';
        try {
            const camera = await navigator.mediaDevices.getUserMedia({
                audio: false,
                video: { facingMode: { ideal: 'environment' }, width: { ideal: 1280 }, height: { ideal: 720 } },
            });
            // Als iemand Stop heeft ingedrukt terwijl de camera nog werd geopend, sluit ik ook de late
            // videostream.
            if (cameraRequest !== request) {
                camera.getTracks().forEach((track) => track.stop());
                return;
            }

            stream = camera;
            video.srcObject = camera;
            video.hidden = false;
            start.hidden = true;
            await video.play();
            if (cameraRequest !== request) return;

            status.textContent = 'Houd de volledige QR-code in beeld.';
            lastRead = 0;
            frame = requestAnimationFrame(readFrame);
        } catch {
            if (cameraRequest !== request) return;

            stopCamera();
            status.textContent = 'De camera kon niet worden geopend. Scan een foto of vul de Track & Trace-code in.';
        }
    });

    stop.addEventListener('click', () => {
        stopCamera();
        start.focus();
    });

    openPhoto.addEventListener('click', () => {
        cancelScan();
        status.textContent = '';
        photo.click();
    });

    // De foto wordt in de browser gelezen. Ik ruim de tijdelijke foto-URL na afloop op.
    photo.addEventListener('change', async () => {
        cancelScan();
        const file = photo.files[0];
        photo.value = '';
        if (!file) return;

        const request = Symbol();
        photoRequest = request;
        status.textContent = 'Foto uitlezen…';
        const url = URL.createObjectURL(file);
        try {
            const picture = new Image();
            picture.src = url;
            await picture.decode();
            if (photoRequest !== request) return;

            const code = readCode(picture, picture.naturalWidth, picture.naturalHeight, 1600);
            if (code) {
                showCode(code);
            } else {
                status.textContent = 'Geen QR-code gevonden. Maak een scherpe foto van de volledige QR-code of vul de Track & Trace-code in.';
            }
        } catch {
            if (photoRequest === request) {
                status.textContent = 'Deze foto kan niet worden geopend. Probeer een andere foto of vul de Track & Trace-code in.';
            }
        } finally {
            URL.revokeObjectURL(url);
        }
    });

    form?.addEventListener('submit', cancelScan);
    window.addEventListener('pagehide', cancelScan);
    document.addEventListener('visibilitychange', () => {
        if (document.hidden) stopCamera();
    });
}
