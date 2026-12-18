const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');
const {JSDOM} = require('jsdom');

const moduleRoot = path.join(__dirname, '../..');
const scripts = [
    'soap-draft-format.js',
    'soap-draft-api.js',
    'soap-draft-dom.js',
    'soap-draft.js'
];
const scriptBase = 'http://openemr.test/interface/modules/custom_modules/oe-mod-soap/public/assets/js/';
const panelHtml = `
    <section data-soap-ai="panel"
        data-draft-url="http://openemr.test/interface/modules/custom_modules/oe-mod-soap/draft.php"
        data-csrf-token="synthetic-csrf-token"
        data-empty-message="Enter text to refine."
        data-placement-note="Draft placed in the SOAP fields. Review before saving."
        data-review-note="Review before saving. Nothing is saved automatically."
        data-reference-label="Reference"
        data-failure-message="The AI draft could not be generated. Refresh the page and try again.">
        <div>
            <label for="soap-ai-input">Clinician’s original text</label>
            <textarea id="soap-ai-input" data-soap-ai="input"></textarea>
            <button type="button" data-soap-ai="button">Generate draft</button>
            <div data-soap-ai="feedback" role="alert" hidden></div>
        </div>
        <div data-soap-ai="output-group" hidden>
            <textarea data-soap-ai="output" readonly></textarea>
        </div>
        <small data-soap-ai="review-note">Review before saving. Nothing is saved automatically.</small>
    </section>
`;
const sections = {
    subjective: 'Knee pain for two weeks, worse with walking.',
    objective: 'Intermittent swelling.',
    assessment: 'Knee pain.',
    plan: 'Continue ibuprofen.'
};

function nativeSoapForm(fieldValues = {}) {
    return `<!doctype html>
        <html><body>
            <form name="soap" method="post" action="/interface/forms/soap/save.php">
                <input type="hidden" name="csrf_token_form" value="native-form-csrf">
                ${['subjective', 'objective', 'assessment', 'plan'].map(name => `
                    <fieldset>
                        <legend>${name}</legend>
                        <div class="form-group">
                            <textarea name="${name}" class="form-control" cols="60" rows="6">${fieldValues[name] || ''}</textarea>
                        </div>
                    </fieldset>
                `).join('')}
                <button type="submit" name="Submit">Save</button>
                <input type="hidden" name="process" value="true">
            </form>
        </body></html>`;
}

async function waitFor(predicate) {
    for (let attempt = 0; attempt < 100; attempt += 1) {
        if (predicate()) {
            return;
        }
        await new Promise(resolve => setTimeout(resolve, 0));
    }
    assert.fail('Timed out waiting for the SOAP draft UI');
}

async function createHarness(draftResponse, fieldValues = {}) {
    const dom = new JSDOM(nativeSoapForm(fieldValues), {
        url: 'http://openemr.test/interface/forms/soap/view_form.php',
        runScripts: 'outside-only'
    });
    const {document} = dom.window;
    const requests = [];
    let submitCount = 0;
    document.querySelector('form[name="soap"]').addEventListener('submit', event => {
        submitCount += 1;
        event.preventDefault();
    });
    dom.window.fetch = async (input, init = {}) => {
        const url = new URL(String(input), dom.window.location.href).href;
        requests.push({url, init});
        if (url.endsWith('/draft-panel.php')) {
            return {ok: true, text: async () => panelHtml};
        }
        if (url.endsWith('/draft.php')) {
            return {ok: true, json: async () => draftResponse};
        }
        throw new Error(`Unexpected request: ${url}`);
    };

    await new Promise(resolve => setTimeout(resolve, 0));
    for (const filename of scripts) {
        const script = document.createElement('script');
        script.src = new URL(filename, scriptBase).href;
        document.head.appendChild(script);
        if (filename === 'soap-draft.js') {
            Object.defineProperty(document, 'currentScript', {
                configurable: true,
                get: () => script
            });
        }
        dom.window.eval(fs.readFileSync(path.join(moduleRoot, 'public/assets/js', filename), 'utf8'));
    }
    await waitFor(() => document.querySelector('[data-soap-ai="button"]'));

    return {dom, document, requests, getSubmitCount: () => submitCount};
}

test('Generate posts the input and CSRF token, fills blank SOAP fields, and does not save', async () => {
    const harness = await createHarness({ok: true, draft: 'labeled draft', sections});
    const {dom, document, requests} = harness;

    try {
        const input = document.querySelector('[data-soap-ai="input"]');
        input.value = '  Patient says knee hurts for two weeks, worse with walking.  ';
        document.querySelector('[data-soap-ai="button"]').click();

        await waitFor(() => document.querySelector('textarea[name="plan"]').value === sections.plan);

        const draftRequest = requests.find(request => request.url.endsWith('/draft.php'));
        assert.ok(draftRequest, 'draft endpoint should be requested');
        assert.equal(draftRequest.init.method, 'POST');
        assert.equal(
            draftRequest.init.headers['Content-Type'],
            'application/x-www-form-urlencoded'
        );
        const body = new URLSearchParams(draftRequest.init.body);
        assert.equal(body.get('input_text'), 'Patient says knee hurts for two weeks, worse with walking.');
        assert.equal(body.get('csrf_token_form'), 'synthetic-csrf-token');

        for (const [name, value] of Object.entries(sections)) {
            assert.equal(document.querySelector(`textarea[name="${name}"]`).value, value);
        }
        assert.deepEqual(
            requests.map(request => new URL(request.url).pathname),
            [
                '/interface/modules/custom_modules/oe-mod-soap/public/draft-panel.php',
                '/interface/modules/custom_modules/oe-mod-soap/draft.php'
            ]
        );
        assert.equal(harness.getSubmitCount(), 0);
    } finally {
        dom.window.close();
    }
});

test('an error response leaves SOAP fields unchanged and displays the error', async () => {
    const originalFields = {
        subjective: 'Existing subjective text',
        objective: 'Existing objective text',
        assessment: 'Existing assessment text',
        plan: 'Existing plan text'
    };
    const harness = await createHarness({
        ok: false,
        code: 'TIMEOUT',
        message: 'AI service request timed out.',
        reference: 'synthetic-ref-123'
    }, originalFields);
    const {dom, document, requests} = harness;

    try {
        document.querySelector('[data-soap-ai="input"]').value = 'synthetic test note';
        document.querySelector('[data-soap-ai="button"]').click();

        await waitFor(() => !document.querySelector('[data-soap-ai="feedback"]').hidden);

        for (const [name, value] of Object.entries(originalFields)) {
            assert.equal(document.querySelector(`textarea[name="${name}"]`).value, value);
        }
        const feedback = document.querySelector('[data-soap-ai="feedback"]');
        assert.match(feedback.textContent, /AI service request timed out\./);
        assert.match(feedback.textContent, /Reference: synthetic-ref-123/);
        assert.deepEqual(
            requests.map(request => new URL(request.url).pathname),
            [
                '/interface/modules/custom_modules/oe-mod-soap/public/draft-panel.php',
                '/interface/modules/custom_modules/oe-mod-soap/draft.php'
            ]
        );
        assert.equal(harness.getSubmitCount(), 0);
    } finally {
        dom.window.close();
    }
});
