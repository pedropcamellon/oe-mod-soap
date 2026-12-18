(function (root) {
    const namespace = root.OeModSoap = root.OeModSoap || {};
    const sectionNames = ['subjective', 'objective', 'assessment', 'plan'];
    const sectionLabels = {
        subjective: 'Subjective',
        objective: 'Objective',
        assessment: 'Assessment',
        plan: 'Plan'
    };

    function hasSoapSections(value) {
        return value !== null
            && typeof value === 'object'
            && !Array.isArray(value)
            && sectionNames.every(function (name) {
                return typeof value[name] === 'string';
            });
    }

    function formatSoapDraft(sections) {
        if (!hasSoapSections(sections)) {
            return null;
        }

        return sectionNames.map(function (name) {
            const text = sections[name].trim();
            return sectionLabels[name] + ':' + (text === '' ? '' : ' ' + text);
        }).join('\n\n');
    }

    function decidePlacement(fieldsEmptyAtClick, fieldsEmptyAtResponse, data) {
        if (data === null || typeof data !== 'object') {
            return {type: 'failure'};
        }

        if (
            fieldsEmptyAtClick
            && fieldsEmptyAtResponse
            && hasSoapSections(data.sections)
        ) {
            return {type: 'sections', sections: data.sections};
        }

        if (typeof data.draft === 'string') {
            return {
                type: 'draft',
                text: hasSoapSections(data.sections) ? formatSoapDraft(data.sections) : data.draft
            };
        }

        return {type: 'failure'};
    }

    namespace.format = {
        areSoapFieldsEmpty: function (values) {
            return values.every(function (value) {
                return value.trim() === '';
            });
        },
        decidePlacement: decidePlacement,
        formatSoapDraft: formatSoapDraft,
        formatSoapLabel: function (name) {
            return sectionLabels[name] || '';
        },
        hasSoapSections: hasSoapSections
    };
}(window));
