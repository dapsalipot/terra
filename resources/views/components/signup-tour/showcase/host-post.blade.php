{{-- Post your trips: a posted trip's price, stops and dates, worded as the trip form's review page words them
     (host/trips/create). All made up. --}}
<x-signup-tour.showcase name="host-post" :size="[28, 16]">
    <div class="tour-show-card is-post">
        <div class="tour-show-top">
            <b>Ridge Traverse</b>
            <span>
                <b>PHP 1,800</b>
                <small>per person</small>
            </span>
        </div>
        <ol>
            <li>
                <b>1. Ridge Trail</b>
                <small>Day 1 · Ranger station to summit camp</small>
                <small>Trail · 1,900 m · 11 km · {{ \App\Support\HikeGrades::band(7) }}</small>
            </li>
            <li>
                <b>2. Twin Falls</b>
                <small>Day 1 · Falls walk, then the ride home</small>
            </li>
        </ol>
        <p class="tour-show-dates"><x-icon.calendar /> 13 Mar · 20 Mar · 3 Apr</p>
    </div>
</x-signup-tour.showcase>
