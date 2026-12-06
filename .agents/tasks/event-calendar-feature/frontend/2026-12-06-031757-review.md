# Event Calendar UI Implementation

Adds a third view toggle "Eventos" to the Reservations page that displays space bookings in a visual calendar format matching the room calendar layout. The implementation includes the SpaceEventCalendar component, event detail dialog, and proper prop passing from the backend.

**Watch for:** Space type name rendering fails due to prop path mismatch (component accesses `space.space_type?.name` but resource provides `space_type_name`). This breaks the calendar header.

**Verdict**: NEEDS_CHANGES

---

## High-level view

The view toggle correctly gates the new "Eventos" button behind `auth.hotel.has_spaces` and passes data through the existing props. The SpaceEventCalendar component mirrors the ReservationCalendar layout—same date navigation, same 14-day grid, same sticky left column—and stacks multiple events per day vertically as designed.

Event detail dialog displays all required fields (space, time, client, amounts) and provides navigation to edit the booking. Vuetify styling and status colors are applied consistently.

Backend properly gates space data behind `has_spaces` check and uses the calendar resource to serialize only necessary fields. The match expression for view filter supports the new 'events' view mode correctly. SpaceBooking queries automatically filter by hotel via the global scope from BelongsToHotel trait, maintaining multi-tenant isolation.

The only issue is that the SpaceResource serializes the space type as a flat `space_type_name` field, but the Vue component tries to access it as a nested object (`space.space_type?.name`). This causes the space type to render as undefined in the calendar header.

---

<details>
<summary>Issues (1)</summary>

1. **Space type prop path mismatch** — Component reads `space.space_type?.name` but SpaceResource serializes it as `space_type_name`. Update the component to access `space.space_type_name` directly.

</details>

<details>
<summary>Details</summary>

### Space type serialization and rendering

The SpaceResource at `app/Http/Resources/SpaceResource.php` returns `space_type_name` as a flat string field:
```
'space_type_name' => $this->whenLoaded('spaceType', fn () => $this->spaceType->name),
```

But the SpaceEventCalendar component at line 118 accesses it as a nested property:
```vue
{{ space.space_type?.name }}
```

This results in undefined rendering for every space's type label. The fix is to read the flat field directly in the component: `space.space_type_name`.

### Event detail dialog

EventDetailDialog displays all required fields: date, time range, client, total, paid amount, and balance. The status badge uses the SpaceBookingStatus enum color. The "Editar evento" button navigates to `/app/space-bookings/{id}`.

### Styling and accessibility

The SpaceEventCalendar component properly reuses Vuetify theme variables and responds to light/dark mode via CSS custom properties. Event chips have hover states with transform and shadow, focus-visible outlines for keyboard navigation, and reduced-motion respects for accessibility.

</details>

<details>
<summary>File map</summary>

- `resources/js/Pages/App/Reservations/Index.vue` — Added import of SpaceEventCalendar, conditional render of "Eventos" button when `auth.hotel.has_spaces`, and display of SpaceEventCalendar in the events view panel.
- `resources/js/Components/SpaceEventCalendar.vue` — New component: displays space bookings in 14-day calendar grid with sticky space name column, event chips stacked vertically, navigation controls, and detail dialog integration.
- `resources/js/Components/EventDetailDialog.vue` — New component: modal showing space event details (date, time, client, amounts) with "Editar evento" button linking to the booking edit page.
- `app/Http/Controllers/App/ReservationController.php` — Updated view filter match to support 'events' mode; added conditional loading of `calendarSpaces` and `calendarSpaceBookings` when `$hotel->spaces()->exists()`.
- `app/Enums/SpaceBookingStatus.php` — Changed completed status color from 'success' to 'surface'.

[Full diff comparison available via `git diff HEAD~1 HEAD`]

</details>
