<style>
    html:not(.dark) .fi-main:has(:is(.fi-resource-faculty-evaluations, .fi-resource-faculty-questionnaires)) {
        background: linear-gradient(145deg, var(--school-primary-100) 0%, var(--school-primary-50) 58%, #fbf8f6 100%);
    }

    html:not(.dark) :is(.fi-resource-faculty-evaluations, .fi-resource-faculty-questionnaires) .fi-header-heading {
        color: var(--school-primary-800);
    }

    :is(.fi-resource-faculty-evaluations, .fi-resource-faculty-questionnaires) .fi-ta-header-cell {
        background-color: var(--school-primary-700);
        color: #fff;
    }

    :is(.fi-resource-faculty-evaluations, .fi-resource-faculty-questionnaires) .fi-ta-header-cell :is(button, svg) {
        color: inherit;
    }

    .pwc-evaluation-section > .fi-section-header {
        border-inline-start: .25rem solid var(--school-primary-600);
        border-radius: .75rem .75rem 0 0;
    }

    html:not(.dark) .pwc-evaluation-section > .fi-section-header,
    html:not(.dark) .pwc-question-groups > .fi-fo-repeater-items > .fi-fo-repeater-item > .fi-fo-repeater-item-header {
        background: var(--school-primary-50);
        color: var(--school-primary-800);
    }

    html:not(.dark) .pwc-question-items .fi-fo-repeater-item {
        outline: 1px solid var(--school-primary-200);
    }

    .pwc-question-preview-group {
        border: 1px solid var(--school-primary-400);
        border-inline-start: .25rem solid var(--school-primary-600);
        border-radius: .5rem;
        padding: .85rem 1rem;
    }

    html:not(.dark) .pwc-question-preview-group {
        background: var(--school-primary-50);
    }
</style>
