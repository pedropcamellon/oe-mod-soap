(function (root) {
    const namespace = root.OeModSoap = root.OeModSoap || {};

    async function getPanel(url) {
        try {
            const response = await fetch(url, {
                credentials: 'same-origin',
                cache: 'no-store'
            });
            if (!response.ok) {
                return null;
            }

            return response.text();
        } catch (error) {
            return null;
        }
    }

    async function generateDraft(url, inputText, csrfToken, referenceLabel) {
        if (typeof top.restoreSession === 'function') {
            top.restoreSession();
        }

        const requestBody = new URLSearchParams({
            input_text: inputText,
            csrf_token_form: csrfToken
        });

        try {
            const response = await fetch(url, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                body: requestBody
            });
            const data = await response.json();
            if (!data.ok) {
                return {
                    ok: false,
                    message: data.reference
                        ? data.message + ' ' + referenceLabel + ': ' + data.reference
                        : data.message
                };
            }

            return {ok: true, data: data};
        } catch (error) {
            return {ok: false, transportError: true};
        }
    }

    namespace.api = {
        generateDraft: generateDraft,
        getPanel: getPanel
    };
}(window));
