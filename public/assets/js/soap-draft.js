(function () {
    const scriptUrl = document.currentScript ? document.currentScript.src : '';

    async function initialize() {
        const form = document.querySelector('form[name="soap"]');
        if (!form) {
            return;
        }

        try {
            const response = await fetch(new URL('../../draft-panel.php', scriptUrl).toString(), {
                credentials: 'same-origin',
                cache: 'no-store'
            });
            if (!response.ok) {
                return;
            }

            const html = await response.text();
            const panelDocument = new DOMParser().parseFromString(html, 'text/html');
            const sourcePanel = panelDocument.querySelector('[data-soap-ai="panel"]');
            if (!sourcePanel) {
                return;
            }

            const panel = document.importNode(sourcePanel, true);
            const input = panel.querySelector('[data-soap-ai="input"]');
            const button = panel.querySelector('[data-soap-ai="button"]');
            const feedback = panel.querySelector('[data-soap-ai="feedback"]');
            const outputGroup = panel.querySelector('[data-soap-ai="output-group"]');
            const output = panel.querySelector('[data-soap-ai="output"]');
            const reviewNote = panel.querySelector('[data-soap-ai="review-note"]');
            const soapFields = ['subjective', 'objective', 'assessment', 'plan'].map(function (name) {
                return {
                    name: name,
                    element: form.querySelector('textarea[name="' + name + '"]')
                };
            });

            if (
                !input
                || !button
                || !feedback
                || !outputGroup
                || !output
                || !reviewNote
                || soapFields.some(function (field) { return !field.element; })
            ) {
                return;
            }

            const firstFieldset = form.querySelector('fieldset');
            if (firstFieldset) {
                form.insertBefore(panel, firstFieldset);
            } else {
                form.prepend(panel);
            }

            button.addEventListener('click', async function () {
                const inputText = input.value.trim();
                if (!inputText) {
                    feedback.textContent = panel.dataset.emptyMessage;
                    feedback.hidden = false;
                    outputGroup.hidden = true;
                    return;
                }

                const fieldsEmptyAtClick = soapFields.every(function (field) {
                    return field.element.value.trim() === '';
                });
                feedback.hidden = true;
                outputGroup.hidden = true;
                button.disabled = true;
                if (typeof top.restoreSession === 'function') {
                    top.restoreSession();
                }

                const requestBody = new URLSearchParams({
                    input_text: inputText,
                    csrf_token_form: panel.dataset.csrfToken
                });

                try {
                    const draftResponse = await fetch(panel.dataset.draftUrl, {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                        body: requestBody
                    });
                    const data = await draftResponse.json();
                    if (!data.ok) {
                        feedback.textContent = data.reference
                            ? data.message + ' ' + panel.dataset.referenceLabel + ': ' + data.reference
                            : data.message;
                        feedback.hidden = false;
                        return;
                    }

                    const fieldsEmptyAtResponse = soapFields.every(function (field) {
                        return field.element.value.trim() === '';
                    });
                    const hasSections = data.sections !== null
                        && typeof data.sections === 'object'
                        && soapFields.every(function (field) {
                            return typeof data.sections[field.name] === 'string';
                        });
                    if (fieldsEmptyAtClick && fieldsEmptyAtResponse && hasSections) {
                        soapFields.forEach(function (field) {
                            field.element.value = data.sections[field.name];
                            field.element.dispatchEvent(new Event('input', {bubbles: true}));
                            field.element.dispatchEvent(new Event('change', {bubbles: true}));
                        });
                        reviewNote.textContent = panel.dataset.placementNote;
                    } else if (typeof data.draft === 'string') {
                        output.value = data.draft;
                        outputGroup.hidden = false;
                        reviewNote.textContent = panel.dataset.reviewNote;
                    } else {
                        feedback.textContent = panel.dataset.failureMessage;
                        feedback.hidden = false;
                    }
                } catch (error) {
                    feedback.textContent = panel.dataset.failureMessage;
                    feedback.hidden = false;
                } finally {
                    button.disabled = false;
                }
            });
        } catch (error) {
            return;
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initialize, {once: true});
    } else {
        initialize();
    }
}());
