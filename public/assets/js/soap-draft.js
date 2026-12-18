(function () {
    const namespace = window.OeModSoap = window.OeModSoap || {};
    const scriptUrl = document.currentScript ? document.currentScript.src : '';

    async function initialize() {
        const form = document.querySelector('form[name="soap"]');
        if (!form) {
            return;
        }

        try {
            const panelUrl = new URL('../../draft-panel.php', scriptUrl);
            const html = await namespace.api.getPanel(panelUrl.toString());
            if (html === null) {
                return;
            }

            const controls = namespace.dom.mountPanel(form, html);
            if (!controls) {
                return;
            }

            controls.button.addEventListener('click', async function () {
                const inputText = controls.input.value.trim();
                if (!inputText) {
                    namespace.dom.showEmptyInput(controls, controls.panel.dataset.emptyMessage);
                    return;
                }

                const fieldsEmptyAtClick = namespace.dom.areSoapFieldsEmpty(controls);
                namespace.dom.hideFeedback(controls);
                controls.button.disabled = true;

                try {
                    const result = await namespace.api.generateDraft(
                        controls.panel.dataset.draftUrl,
                        inputText,
                        controls.panel.dataset.csrfToken,
                        controls.panel.dataset.referenceLabel
                    );
                    if (!result.ok) {
                        namespace.dom.showFeedback(
                            controls,
                            result.transportError
                                ? controls.panel.dataset.failureMessage
                                : result.message
                        );
                        return;
                    }

                    const fieldsEmptyAtResponse = namespace.dom.areSoapFieldsEmpty(controls);
                    const placement = namespace.format.decidePlacement(
                        fieldsEmptyAtClick,
                        fieldsEmptyAtResponse,
                        result.data
                    );
                    if (placement.type === 'sections') {
                        namespace.dom.fillSoapFields(
                            controls,
                            placement.sections,
                            controls.panel.dataset.placementNote
                        );
                    } else if (placement.type === 'draft') {
                        namespace.dom.showDraft(
                            controls,
                            placement.text,
                            controls.panel.dataset.reviewNote
                        );
                    } else {
                        namespace.dom.showFailure(controls, controls.panel.dataset.failureMessage);
                    }
                } catch (error) {
                    namespace.dom.showFailure(controls, controls.panel.dataset.failureMessage);
                } finally {
                    controls.button.disabled = false;
                }
            });
        } catch (error) {
            return;
        }
    }

    namespace.init = initialize;

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initialize, {once: true});
    } else {
        initialize();
    }
}());
