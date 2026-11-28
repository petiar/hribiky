// „Nahlásiť problém“ na detaile hríbika (templates/map/_report_modal.html.twig → MushroomReportController).
(function () {
    const form = document.getElementById('reportForm');
    if (!form) return;

    const duplicateBox = document.getElementById('reportDuplicate');
    const text = document.getElementById('reportText');
    const textLabel = form.querySelector('label[for="reportText"]');
    const errorBox = document.getElementById('reportError');
    const thanks = document.getElementById('reportThanks');
    const submit = document.getElementById('reportSubmit');
    const submitLabel = submit.textContent;

    const selectedType = () => form.querySelector('input[name="type"]:checked');

    // Podľa typu: výber pôvodného hríbika pri duplicite, povinná poznámka pri niektorých typoch.
    form.addEventListener('change', function (e) {
        if (e.target.name !== 'type') return;
        const type = e.target;
        duplicateBox.classList.toggle('d-none', type.dataset.needsDuplicate !== '1');
        const required = type.dataset.requiresText === '1';
        textLabel.textContent = required ? textLabel.dataset.labelRequired : textLabel.dataset.label;
        text.required = required;
        errorBox.classList.add('d-none');
    });

    const showError = function (message) {
        errorBox.textContent = message || errorBox.dataset.general;
        errorBox.classList.remove('d-none');
    };

    form.addEventListener('submit', async function (e) {
        e.preventDefault();
        errorBox.classList.add('d-none');

        const type = selectedType();
        if (!type) {
            showError(errorBox.dataset.noType);
            form.querySelector('input[name="type"]').focus();
            return;
        }

        const data = new FormData(form);
        // Výber pôvodného hríbika sa posiela len pri duplicite (pole je skryté, ale vo formulári ostáva).
        if (type.dataset.needsDuplicate !== '1') data.delete('duplicate_of');

        submit.disabled = true;
        submit.textContent = submit.dataset.sending;
        try {
            const res = await fetch(form.action, { method: 'POST', body: data, headers: { 'Accept': 'application/json' } });
            const json = await res.json().catch(() => null);
            if (res.ok && json && json.status === 'ok') {
                form.querySelector('.report-form-fields').classList.add('d-none');
                thanks.textContent = json.message;
                thanks.classList.remove('d-none');
                submit.classList.add('d-none');
            } else {
                showError(json && json.message);
            }
        } catch (err) {
            showError(null);
        } finally {
            submit.disabled = false;
            submit.textContent = submitLabel;
        }
    });
})();
