(function (root) {
    const namespace = root.OeModSoap = root.OeModSoap || {};
    const sectionNames = ['subjective', 'objective', 'assessment', 'plan'];

    function insertPanel(form, panel) {
        const firstFieldset = form.querySelector('fieldset');
        if (firstFieldset) {
            form.insertBefore(panel, firstFieldset);
        } else {
            form.prepend(panel);
        }
    }

    function mountPanel(form, html) {
        const panelDocument = new DOMParser().parseFromString(html, 'text/html');
        const sourcePanel = panelDocument.querySelector('[data-soap-ai="panel"]');
        if (!sourcePanel) {
            return null;
        }

        const panel = document.importNode(sourcePanel, true);
        if (panel.querySelector('[data-soap-ai="context-message"]')) {
            insertPanel(form, panel);
            return null;
        }

        const input = panel.querySelector('[data-soap-ai="input"]');
        const button = panel.querySelector('[data-soap-ai="button"]');
        const feedback = panel.querySelector('[data-soap-ai="feedback"]');
        const outputGroup = panel.querySelector('[data-soap-ai="output-group"]');
        const output = panel.querySelector('[data-soap-ai="output"]');
        const reviewNote = panel.querySelector('[data-soap-ai="review-note"]');
        const soapFields = sectionNames.map(function (name) {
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
            return null;
        }

        insertPanel(form, panel);
        return {
            panel: panel,
            input: input,
            button: button,
            feedback: feedback,
            outputGroup: outputGroup,
            output: output,
            reviewNote: reviewNote,
            soapFields: soapFields
        };
    }

    namespace.dom = {
        areSoapFieldsEmpty: function (controls) {
            return namespace.format.areSoapFieldsEmpty(controls.soapFields.map(function (field) {
                return field.element.value;
            }));
        },
        fillSoapFields: function (controls, sections, note) {
            controls.soapFields.forEach(function (field) {
                field.element.value = sections[field.name];
                field.element.dispatchEvent(new Event('input', {bubbles: true}));
                field.element.dispatchEvent(new Event('change', {bubbles: true}));
            });
            controls.reviewNote.textContent = note;
        },
        mountPanel: mountPanel,
        showDraft: function (controls, draft, note) {
            controls.output.value = draft;
            controls.outputGroup.hidden = false;
            controls.reviewNote.textContent = note;
        },
        showEmptyInput: function (controls, message) {
            controls.feedback.textContent = message;
            controls.feedback.hidden = false;
            controls.outputGroup.hidden = true;
        },
        showFailure: function (controls, message) {
            controls.feedback.textContent = message;
            controls.feedback.hidden = false;
        },
        showFeedback: function (controls, message) {
            controls.feedback.textContent = message;
            controls.feedback.hidden = false;
            controls.outputGroup.hidden = true;
        },
        hideFeedback: function (controls) {
            controls.feedback.hidden = true;
            controls.outputGroup.hidden = true;
        }
    };
}(window));
