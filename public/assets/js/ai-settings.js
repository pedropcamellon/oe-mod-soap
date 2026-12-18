(function () {
    const button = document.getElementById('test-connection');
    const result = document.getElementById('test-result');
    if (!button || !result) {
        return;
    }

    button.addEventListener('click', async function () {
        button.disabled = true;
        result.hidden = false;
        result.className = 'alert alert-info mt-3';
        result.textContent = button.dataset.testingMessage;

        try {
            const response = await fetch(button.dataset.testUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                body: new URLSearchParams({
                    csrf_token_form: button.dataset.csrfToken
                })
            });
            const data = await response.json();
            const parts = [data.message];
            if (data.reference) {
                parts.push(button.dataset.referenceLabel + ': ' + data.reference);
            }
            if (data.ok) {
                parts.push(button.dataset.endpointReachableLabel + ': ' + data.reachable);
                parts.push(button.dataset.modelAvailableLabel + ': ' + data.model_available);
            }
            result.textContent = parts.join(' ');
            result.className = data.ok ? 'alert alert-success mt-3' : 'alert alert-warning mt-3';
        } catch (error) {
            result.textContent = button.dataset.fetchErrorMessage;
            result.className = 'alert alert-warning mt-3';
        } finally {
            button.disabled = false;
        }
    });
}());
