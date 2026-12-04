@php
    $money = fn (float $amount): string => '$'.number_format($amount, 2).' '.$currency;
    $t = fn (string $key, array $replace = []): string => __('mail.hotel_report.'.$key, $replace);
@endphp
<x-mail::message>
# {{ $hotel->name }}

{{ $t('greeting') }}

{{ $t('intro', ['report' => $type->label(), 'hotel' => $hotel->name, 'date' => $date]) }}

{{ $t('requested_by', ['user' => $requestedBy->name, 'role' => $requesterRole]) }}

@if ($type === \App\Enums\HotelReportType::LowSupplies)
@php
    $supplies = collect($data['supplies']);
    $groups = [
        'out_of_stock' => $supplies->where('status', 'out_of_stock'),
        'low' => $supplies->where('status', 'low'),
    ];
@endphp
@if ($supplies->isEmpty())
{{ $t('low_supplies.all_sufficient') }}
@else
@foreach ($groups as $status => $items)
@if ($items->isNotEmpty())
## {{ $t('low_supplies.'.$status) }} ({{ $items->count() }})

@foreach ($items as $supply)
- **{{ $supply['name'] }}** ({{ $supply['category'] }}){{ $supply['last_updated'] ? ', '.$t('low_supplies.updated', ['date' => $supply['last_updated']]) : '' }}@if (filled($supply['notes'])). {{ $t('low_supplies.note', ['notes' => $supply['notes']]) }}@endif

@endforeach

@endif
@endforeach
@endif
@elseif ($type === \App\Enums\HotelReportType::TodaySummary)
## {{ $t('today_summary.arrivals', ['count' => $data['arrivals']['count']]) }}

@forelse ($data['arrivals']['reservations'] as $movement)
- {{ $movement['guest_name'] }}: {{ $movement['room_name'] }} ({{ $movement['reservation_code'] }}, {{ $movement['status'] }})
@empty
{{ $t('today_summary.none') }}
@endforelse

## {{ $t('today_summary.departures', ['count' => $data['departures']['count']]) }}

@forelse ($data['departures']['reservations'] as $movement)
- {{ $movement['guest_name'] }}: {{ $movement['room_name'] }} ({{ $movement['reservation_code'] }}, {{ $movement['status'] }})
@empty
{{ $t('today_summary.none') }}
@endforelse

## {{ $t('today_summary.rooms') }}

- {{ $t('today_summary.rooms_active', ['count' => $data['rooms']['active']]) }}
- {{ $t('today_summary.rooms_occupied', ['count' => $data['rooms']['occupied']]) }}
- {{ $t('today_summary.rooms_cleaning', ['count' => $data['rooms']['cleaning']]) }}
- {{ $t('today_summary.rooms_maintenance', ['count' => $data['rooms']['maintenance']]) }}

## {{ $t('today_summary.supplies') }}

- {{ $t('today_summary.supplies_out', ['count' => $data['supplies']['out_of_stock']]) }}
- {{ $t('today_summary.supplies_low', ['count' => $data['supplies']['low']]) }}
@elseif ($type === \App\Enums\HotelReportType::RoomsStatus)
{{ $t('rooms_status.summary', ['occupied' => $data['counts']['occupied'], 'reserved' => $data['counts']['reserved_today'], 'free' => $data['counts']['free']]) }}

@forelse ($data['rooms'] as $room)
- **{{ $room['room_name'] }}** ({{ $room['room_type'] }}): {{ $t('rooms_status.state_'.$room['occupancy']) }}, {{ mb_strtolower($room['physical_status_label']) }}@if ($room['occupancy'] === 'occupied'). {{ $t('rooms_status.guest', ['guest' => $room['guest_name'], 'date' => $room['check_out_date']]) }}@elseif ($room['occupancy'] === 'reserved'). {{ $t('rooms_status.reserved_for', ['guest' => $room['guest_name']]) }}@endif

@empty
{{ $t('rooms_status.none') }}
@endforelse
@else
{{ $t('monthly_balance.period', ['from' => $data['date_from'], 'to' => $data['date_to']]) }}

- {{ $t('monthly_balance.income', ['amount' => $money($data['income']['collected'])]) }}
- {{ $t('monthly_balance.refunds', ['amount' => $money($data['income']['refunded'])]) }}
- {{ $t('monthly_balance.net_income', ['amount' => $money($data['income']['net'])]) }}
@if ($data['events']['visible'])
- {{ $t('monthly_balance.events', ['amount' => $money($data['events']['collected'])]) }}
@endif
- {{ $t('monthly_balance.staff', ['amount' => $money($data['staff']['total'])]) }}
- {{ $t('monthly_balance.expenses', ['amount' => $money($data['expenses']['total'])]) }}
- **{{ $t('monthly_balance.net_profit', ['amount' => $money($data['net_profit'])]) }}**

@if (count($data['expenses']['by_category']) > 0)
## {{ $t('monthly_balance.expenses_by_category') }}

@foreach ($data['expenses']['by_category'] as $category)
- {{ $category['label'] }}: {{ $money($category['amount']) }}
@endforeach
@endif
@endif

<x-mail::button :url="url('/app')">
{{ $t('action') }}
</x-mail::button>

{{ $t('footer') }}

{{ $t('salutation') }}
</x-mail::message>
