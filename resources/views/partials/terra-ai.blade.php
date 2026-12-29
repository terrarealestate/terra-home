{{-- Terra AI panel, on every public page. Opened by [data-ai-open], or by a link to /#ai
     (/#ai=your question also asks it), so the other Terra platforms can link to it.
     Behaviour: resources/js/terra-ai.js. --}}
@php
    $suggestions = [
        '3 bedroom house for rent in Kicukiro',
        'Plot for sale in Gasabo under 30M',
        'I need help managing my tenants',
        'Find me an agent',
        'How do I list my property?',
    ];
@endphp
<aside class="offcanvas offcanvas-end terra-ai" id="terraAi" tabindex="-1" aria-labelledby="terraAiTitle"
       data-terra-ai data-endpoint="{{ route('ai.assistant') }}">
    <div class="terra-ai-head">
        <span class="terra-ai-mark" aria-hidden="true"><i class="bi bi-stars"></i></span>
        <div>
            <h2 id="terraAiTitle">Terra AI</h2>
            <p>One assistant for every Terra platform</p>
        </div>
        <button type="button" class="terra-ai-btn" data-ai-reset title="New conversation" aria-label="New conversation"><i class="bi bi-plus-lg"></i></button>
        <button type="button" class="terra-ai-btn" data-bs-dismiss="offcanvas" aria-label="Close"><i class="bi bi-x-lg"></i></button>
    </div>

    <div class="terra-ai-thread" data-ai-thread aria-live="polite">
        <div data-ai-welcome>
            <p>Tell me what you need in your own words. I search the marketplace, brokerage and rentals together.</p>
            <div class="terra-ai-suggestions">
                @foreach ($suggestions as $suggestion)
                    <button type="button" data-ai-suggest>{{ $suggestion }}</button>
                @endforeach
            </div>
        </div>
    </div>

    <form class="terra-ai-form" data-ai-form autocomplete="off">
        <label for="terraAiInput" class="visually-hidden">Ask Terra AI</label>
        <input id="terraAiInput" type="text" maxlength="500" placeholder="e.g. 2 bedroom apartment in Kigali under 600k">
        <button type="submit" class="btn btn-primary" aria-label="Send"><i class="bi bi-arrow-right"></i></button>
    </form>
</aside>
