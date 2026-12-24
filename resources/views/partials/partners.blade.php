{{-- "We are Trusted by" logo strip (managed in Admin → Partners). Hidden when there are no active partners. --}}
@php
    $partners = \App\Models\Partner::active()->ordered()->get();
    // Below 4 logos a loop would show the same logo several times at once, so they stand still.
    $moving = $partners->count() >= 4;
    // Each half of the track must be wider than the container, or the loop shows a gap.
    $perHalf = $moving ? (int) ceil(8 / $partners->count()) * $partners->count() : $partners->count();
    $total = $moving ? $perHalf * 2 : $perHalf;
@endphp

@if ($partners->isNotEmpty())
    <section class="section partners-section {{ $class ?? '' }}" id="partners">
        <div class="container">
            <div class="section-head" data-reveal>
                <h2 class="section-title">We are Trusted by</h2>
            </div>

            <div class="partner-strip {{ $moving ? 'is-moving' : '' }}" data-reveal>
                <ul class="partner-track" style="--partner-duration: {{ $perHalf * 4 }}s">
                    @for ($i = 0; $i < $total; $i++)
                        @php
                            $partner = $partners[$i % $partners->count()];
                            $copy = $i >= $partners->count(); // repeats are visual only: hidden from screen readers and Tab
                            $tag = $partner->url ? 'a' : 'div';
                        @endphp
                        <li @if ($copy) class="is-copy" aria-hidden="true" @endif>
                            <{{ $tag }} class="partner-logo" title="{{ $partner->name }}"
                                @if ($partner->url) href="{{ $partner->url }}" target="_blank" rel="noopener" @if ($copy) tabindex="-1" @endif @endif>
                                @if ($partner->logo)
                                    <img src="{{ $partner->logoUrl() }}" alt="{{ $copy ? '' : $partner->name }}" decoding="async">
                                @else
                                    <span class="partner-name">{{ $partner->name }}</span>
                                @endif
                            </{{ $tag }}>
                        </li>
                    @endfor
                </ul>
            </div>
        </div>
    </section>
@endif
