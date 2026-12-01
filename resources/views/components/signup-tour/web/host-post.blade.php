{{-- Post your trips: the trip form's last page, "Review & publish" (host/trips/create), which shows the most of a
     posted trip in one look. All made up. --}}
@php($pencil = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M4 20h4L19 9a2.8 2.8 0 0 0-4-4L4 16z"/></svg>')
<x-signup-tour.window name="host-post" url="joinr.ph/host/trips/create">
    <div class="tour-web-body is-review">
        <b class="tour-web-h1">Review &amp; publish</b>
        <div class="tour-web-cols is-review">
            <div class="tour-web-stack">
                <div class="tour-web-sec">
                    <span class="tour-web-sechead"><b>Where you're going</b><em>{!! $pencil !!} Edit</em></span>
                    <div>
                        <p><b>1. Ridge Trail</b> · Philippines</p>
                        <p><b>Day 1</b> · Ranger station to summit camp</p>
                        <p><b>Trail</b> · 1,900 m · 11 km · {{ \App\Support\HikeGrades::band(7) }}</p>
                        <p class="is-stop"><b>2. Twin Falls</b> · Philippines</p>
                        <p><b>Day 1</b> · Falls walk, then the ride home</p>
                    </div>
                </div>
                <div class="tour-web-sec">
                    <span class="tour-web-sechead"><b>What's included</b><em>{!! $pencil !!} Edit</em></span>
                    <div>
                        <span class="tour-web-included">
                            @foreach(['Guide', 'Transport', 'Camp meals', 'Trail fees'] as $item)
                                <span><x-icon.check /> {{ $item }}</span>
                            @endforeach
                        </span>
                    </div>
                </div>
            </div>

            <div class="tour-web-stack">
                <div class="tour-web-sec">
                    <span class="tour-web-sechead"><b>The trip</b><em>{!! $pencil !!} Edit</em></span>
                    <div>
                        <p><b class="is-title">Ridge Traverse</b></p>
                        <span class="tour-web-summary">
                            <span><small>Price</small><b>PHP 1,800</b></span>
                            <span><small>Cover</small><b>Uploaded</b></span>
                            <span><small>Length</small><b>2 days</b></span>
                        </span>
                    </div>
                </div>
                <div class="tour-web-sec">
                    <span class="tour-web-sechead"><b>Logistics</b><em>{!! $pencil !!} Edit</em></span>
                    <div>
                        <small class="is-label">Departures</small>
                        @foreach(['Sat 13 Mar → Sun 14 Mar', 'Sat 20 Mar → Sun 21 Mar', 'Sat 3 Apr → Sun 4 Apr'] as $dates)
                            <p>{{ $dates }} · up to 12 joiners</p>
                        @endforeach
                        <small class="is-label">Pickup points</small>
                        <p><b>City terminal</b> · 4:00 AM <i class="is-pinned">· pinned</i></p>
                    </div>
                </div>
            </div>
        </div>
        <em class="tour-web-btn is-solid is-wide">Publish trip</em>
    </div>
</x-signup-tour.window>
