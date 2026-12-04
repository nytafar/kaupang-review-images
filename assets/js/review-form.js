/**
 * The product review form (Reviews\Form). The form works without this file; it adds:
 * a preview with a Remove button, the question about using the photo, phone photos scaled down to fit the size limit,
 * and the form opened when the URL points at it.
 */
const MAX_EDGE = 1600;

// A phone photo is over the limit as taken. Returns null when the browser can't read it.
async function shrink(file) {
    try {
        const bitmap = await createImageBitmap(file);
        const scale = Math.min(1, MAX_EDGE / Math.max(bitmap.width, bitmap.height));
        const canvas = document.createElement('canvas');
        canvas.width = Math.round(bitmap.width * scale);
        canvas.height = Math.round(bitmap.height * scale);
        const context = canvas.getContext('2d');
        context.fillStyle = '#fff'; // JPEG has no transparency
        context.fillRect(0, 0, canvas.width, canvas.height);
        context.drawImage(bitmap, 0, 0, canvas.width, canvas.height);
        const blob = await new Promise((done) => canvas.toBlob(done, 'image/jpeg', 0.85));
        return blob && new File([blob], file.name.replace(/\.\w+$/, '') + '.jpg', { type: 'image/jpeg' });
    } catch {
        return null;
    }
}

async function fit(input) {
    const file = input.files[0];
    const max = Number(input.dataset.maxBytes);
    input.setCustomValidity('');
    if (!file || file.size <= max) {
        return;
    }

    // Set first: a submit while the photo is being scaled is stopped, not sent without it.
    input.setCustomValidity(input.dataset.tooLarge);
    const smaller = await shrink(file);
    if (input.files[0] !== file) {
        return; // another picture was chosen meanwhile
    }
    if (smaller && smaller.size <= max) {
        const transfer = new DataTransfer();
        transfer.items.add(smaller);
        input.files = transfer.files;
        input.setCustomValidity('');
    } else {
        input.reportValidity();
    }
}

// The question about using a photo comes and goes with the photo, unanswered each time.
function askConsent(input) {
    const template = document.querySelector(`template[data-for="${input.id}"]`);
    if (!template) {
        return;
    }
    document.querySelector('.comment-form-image-consent')?.remove();
    if (input.files.length) {
        template.after(template.content.cloneNode(true));
    }
}

function preview(input) {
    const field = input.parentElement;
    const old = field.querySelector('img');
    if (old) {
        URL.revokeObjectURL(old.src);
        old.remove();
        field.querySelector('button').remove();
    }
    askConsent(input);
    if (!input.files.length) {
        return;
    }

    const parts = field.querySelector('template').content.cloneNode(true);
    parts.querySelector('img').src = URL.createObjectURL(input.files[0]);
    parts.querySelector('button').addEventListener('click', () => {
        input.value = '';
        input.setCustomValidity('');
        preview(input);
        input.focus();
    });
    field.append(parts);
}

for (const input of document.querySelectorAll('.kaupang-review-form input[type="file"]')) {
    input.addEventListener('change', () => {
        preview(input);
        fit(input);
    });
}

// A link to the form (#review_form, #respond, …) lands on it open.
function openTarget() {
    // Not :target, which the browser sets after this script has run.
    if (document.getElementById(location.hash.slice(1))?.closest('#review_form_wrapper')) {
        document.querySelector('.kaupang-review-form').open = true;
    }
}
openTarget();
window.addEventListener('hashchange', openTarget);
