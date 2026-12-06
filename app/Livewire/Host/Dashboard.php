<?php

namespace App\Livewire\Host;

use App\Models\Reservation;
use App\Models\TripDeparture;
use App\Services\FinanceReport;
use App\Support\DaySpan;
use App\Support\HostCompleteness;
use App\Support\PaymentDetails;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Url;
use Livewire\Component;

class Dashboard extends Component
{
    /** The month on screen, as YYYY-MM. In the URL so a host can link to a month. */
    #[Url]
    public string $month = '';

    /** 'grid' or 'list'. In the URL so a host's preference survives a reload. */
    #[Url]
    public string $view = 'grid';

    public function setView(string $view): void
    {
        $this->view = $view === 'list' ? 'list' : 'grid';
    }

    /**
     * Which day the phone-sized calendar is showing trips for.
     *
     * A 375px screen gives each column about 48 pixels — enough for a dot, nowhere near
     * enough for a trip title. So on a phone the grid marks which days have trips and
     * this holds the one whose trips are listed underneath.
     */
    public string $selectedDate = '';

    public function selectDate(string $date): void
    {
        // Tapping only ever selects. An empty value means "nothing chosen yet", which
        // render() refills with the soonest day — so a toggle-off could never stick, and
        // no calendar lets you deselect a day anyway.
        $this->selectedDate = $date;
    }

    public function mount(): void
    {
        $this->month = $this->month ?: now()->format('Y-m');
    }

    public function shiftMonth(int $by): void
    {
        $this->month = $this->cursor()->addMonths($by)->format('Y-m');
    }

    public function today(): void
    {
        $this->month = now()->format('Y-m');
    }

    /** First day of the month being viewed. Falls back to today on a malformed URL. */
    private function cursor(): Carbon
    {
        try {
            // The `!` matters: without it Carbon fills unparsed fields from today, so on the
            // 31st "2026-06" parses as 31 June and overflows to 1 July — the dashboard would
            // silently show the wrong month for any short month, a few days every month.
            return Carbon::createFromFormat('!Y-m', $this->month)->startOfMonth();
        } catch (\Throwable) {
            return now()->startOfMonth();
        }
    }

    /**
     * What is waiting on the host, one row each, soonest departure first.
     *
     * Two kinds, both things only the host can clear: a payment proof to confirm, and a refund to
     * send. Counted per departure in one grouped query each, so the list costs three queries however
     * many bookings there are, and every row opens the roster where the work is done.
     *
     * @param  Collection<int, int>  $departureIds
     * @return Collection<int, array{key: string, text: string, departure: TripDeparture}>
     */
    private function needs(Collection $departureIds): Collection
    {
        $count = fn ($query) => $query->whereIn('trip_departure_id', $departureIds)
            ->selectRaw('trip_departure_id, count(*) as n')->groupBy('trip_departure_id')->pluck('n', 'trip_departure_id');

        $proofs = $count(Reservation::where('status', 'payment_submitted'));
        $refunds = $count(Reservation::where('refund_due', '>', 0)->whereNull('refunded_at'));

        return TripDeparture::with('trip')
            ->whereIn('id', $proofs->keys()->merge($refunds->keys())->unique())
            ->orderBy('starts_at')
            ->get()
            ->flatMap(fn (TripDeparture $d) => array_filter([
                $proofs->has($d->id) ? ['key' => 'proof-'.$d->id, 'departure' => $d,
                    'text' => $proofs[$d->id].' '.Str::plural('payment', $proofs[$d->id]).' to confirm'] : null,
                $refunds->has($d->id) ? ['key' => 'refund-'.$d->id, 'departure' => $d,
                    'text' => $refunds[$d->id].' '.Str::plural('refund', $refunds[$d->id]).' to send'] : null,
            ]))
            ->take(6)
            ->values();
    }

    public function render()
    {
        $host = Auth::user();
        $missingPayment = PaymentDetails::missing($host->hostProfile?->payment_methods);
        $tripIds = $host->trips()->pluck('id');
        $departureIds = TripDeparture::whereIn('trip_id', $tripIds)->pluck('id');

        $cursor = $this->cursor();

        // The grid shows whole weeks, so it spills into the neighbouring months.
        $gridStart = $cursor->copy()->startOfWeek(Carbon::MONDAY);
        $gridEnd = $cursor->copy()->endOfMonth()->endOfWeek(Carbon::SUNDAY);

        /*
         * Overlapping, not starting-inside: a traverse that left on the 30th of last month and
         * comes back on the 2nd of this one belongs in both grids. Filtering on `starts_at`
         * alone made the days a host was actually away look free.
         */
        $departures = DaySpan::group(
            TripDeparture::whereIn('trip_id', $tripIds)
                ->overlapping($gridStart, $gridEnd)
                ->with(['trip.place', 'reservations'])
                ->orderBy('starts_at')
                ->get(),
            fn (TripDeparture $d) => [$d->starts_at, $d->ends_at],
            $gridStart,
            $gridEnd,
        );

        // Default to the soonest day in this month that actually has something on it.
        $withTrips = $departures->keys()->sort()->values();

        if ($this->selectedDate === '' || ! $departures->has($this->selectedDate)) {
            $this->selectedDate = $withTrips->first(fn ($d) => $d >= now()->toDateString())
                ?? $withTrips->last()
                ?? '';
        }

        $days = collect();
        for ($day = $gridStart->copy(); $day->lte($gridEnd); $day->addDay()) {
            $days->push([
                'date' => $day->copy(),
                'inMonth' => $day->month === $cursor->month,
                'isToday' => $day->isToday(),
                'departures' => $departures->get($day->toDateString(), collect()),
            ]);
        }

        return view('livewire.host.dashboard', [
            'host' => $host,
            'cursor' => $cursor,
            'weeks' => $days->chunk(7),
            // Unique: a multi-day departure sits in several day buckets, and the header counts
            // trips, not trip-days.
            'monthDepartures' => $departures->flatten()->unique('id')->values(),
            'isList' => $this->view === 'list',
            // The gate: a host without usable payment details has no trip shown to anyone (Trip::scopePayable).
            'onHold' => $missingPayment !== [],
            'missingPayment' => $missingPayment,
            'publishedCount' => $host->trips()->published()->count(),
            'tripCount' => $tripIds->count(),
            'completeness' => HostCompleteness::for($host),
            'money' => FinanceReport::totals([$host->id]),
            'currency' => $host->hostProfile?->currency ?? 'PHP',
            'needs' => $this->needs($departureIds),
            'selectedDepartures' => $departures->get($this->selectedDate, collect()),
            'toConfirm' => Reservation::whereIn('trip_departure_id', $departureIds)
                ->where('status', 'payment_submitted')->count(),
            'awaitingPayment' => Reservation::whereIn('trip_departure_id', $departureIds)
                ->whereIn('status', ['pending', 'awaiting_payment'])->count(),
            'confirmedGuests' => (int) Reservation::whereIn('trip_departure_id', $departureIds)
                ->where('status', 'confirmed')->sum('party_size'),
            // A called-off date has no booking left to run, so it is not "next". A taken-down trip stays: its bookings are still the host's.
            'nextUp' => TripDeparture::whereIn('trip_id', $tripIds)
                ->where('starts_at', '>', now())
                ->where('status', '!=', 'cancelled')
                ->with('trip')
                ->orderBy('starts_at')
                ->take(3)
                ->get(),
        ])->layout('components.layouts.host', ['title' => 'joinr.ph · Dashboard']);
    }
}
