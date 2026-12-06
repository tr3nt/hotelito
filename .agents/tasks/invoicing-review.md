# Invoicing Control Feature Review – Third Pass

## Summary
This is a follow-up review of the invoicing control feature. The previous review (second pass) identified four blockers; one was subsequently fixed (ReservationController now passes InvoiceStatus::options()). **Two blockers remain unfixed** and prevent the feature from reaching production. The core business logic, enum, migrations, models, controller endpoint, routes, and test suite are well-implemented and fully functional.

## Verification Performed
- Examined all source files and their current state
- Confirmed all 8 tests pass (25 assertions): `php artisan test tests/Feature/ReservationInvoicingTest.php`
- Reviewed enum implementation, migrations, model configurations, controller logic, and resource serialization
- Verified multi-tenant isolation, permissions, and state transition logic
- Verified RFC normalization, invoice timestamp assignment, and filtering
- Confirmed ReservationResource includes invoice and guest fiscal fields

## Blockers Remaining

### 1. Guest Fiscal Fields Not Accepted in Form Requests
**File:** `app/Http/Requests/App/StoreGuestRequest.php` (lines 24–46)  
**Requirement:** "Permite guardar y actualizar los 5 campos fiscales opcionales en crear/editar huésped"  
**Issue:** The five fiscal columns (rfc, business_name, fiscal_zip_code, tax_regime, cfdi_use) are not in the validation rules of StoreGuestRequest. These fields exist in the Guest model's $fillable (lines 24–30 of Guest.php) and in the migration (2026_12_06_020000_add_fiscal_data_to_guests_table.php), but form submission will reject them silently and they will not persist.  
**Evidence:**
- Current rules() method includes: first_name, last_name, email, phone, document_type, document_number, country, city, is_vip, notes
- Zero fiscal fields in validation
- Grep confirms no mention: `grep -n "rfc\|business_name\|fiscal_zip_code\|tax_regime\|cfdi_use" app/Http/Requests/App/StoreGuestRequest.php` returns no matches
- UpdateGuestRequest extends StoreGuestRequest, inheriting the gap

**Consequence:** Users cannot save guest fiscal data via guest creation or edit forms. Frontend forms will show fiscal input fields but backend rejects them, creating a broken user experience. The invoicing workflow breaks because CFDI requires guest fiscal identification.

**Correction:** Add five rules to StoreGuestRequest.rules() after line 45:
```php
'rfc' => ['nullable', 'string', 'max:20'],
'business_name' => ['nullable', 'string', 'max:180'],
'fiscal_zip_code' => ['nullable', 'string', 'max:10'],
'tax_regime' => ['nullable', 'string', 'max:100'],
'cfdi_use' => ['nullable', 'string', 'max:100'],
```

Also add to messages() array for consistent user communication (optional but recommended).

---

### 2. GuestResource Missing Fiscal Fields in Serialization
**File:** `app/Http/Resources/GuestResource.php` (lines 18–33)  
**Requirement:** "Response includes guest fiscal data"  
**Issue:** GuestResource.toArray() does not include any of the five fiscal fields. While this resource is used in guest lists and guest detail endpoints (GuestController line 42: `return new GuestResource($guest)`), when guest data is serialized for the frontend, fiscal data is omitted.  
**Evidence:**
- Current toArray() includes: id, first_name, last_name, full_name, email, phone, document_type, document_type_label, document_number, country, city, is_vip, notes, created_at
- Zero fiscal fields
- Grep confirms no mention: `grep -n "rfc\|business_name\|fiscal_zip_code\|tax_regime\|cfdi_use" app/Http/Resources/GuestResource.php` returns no matches
- Guest model has fiscal fields in $fillable (lines 24–30)
- Migrations add all five columns

**Consequence:** Fiscal data saved on a guest cannot be retrieved and displayed to the frontend. Guest edit forms cannot prepopulate fiscal fields when editing an existing guest. The UI cannot display the fiscal data needed for invoicing, even if data were somehow saved to the database.

**Correction:** Add five fields to GuestResource.toArray() after line 32 (before closing bracket):
```php
'rfc' => $this->rfc,
'business_name' => $this->business_name,
'fiscal_zip_code' => $this->fiscal_zip_code,
'tax_regime' => $this->tax_regime,
'cfdi_use' => $this->cfdi_use,
```

---

## Fixed Blockers

✓ **ReservationController Now Passes InvoiceStatus::options() to View**
- File: `app/Http/Controllers/App/ReservationController.php`, line 118
- Change: Added `'invoiceStatuses' => InvoiceStatus::options(),` to the return array
- Status: RESOLVED — Frontend can now render invoice_status filter options

---

## Passes (Well-Implemented)

✓ InvoiceStatus enum with NotRequired, Pending, Invoiced cases  
✓ label() and color() methods follow ReservationStatus pattern correctly  
✓ options() static method provides array for frontend select/chips  
✓ Guest model $fillable includes all 5 fiscal fields (lines 24–30)  
✓ RFC normalization in Guest boot() (uppercase, trim, no spaces, lines 60–71)  
✓ Reservation model $fillable includes invoice fields (lines 36–42)  
✓ Reservation $casts properly cast invoice_status to InvoiceStatus enum  
✓ State transition logic: requires_invoice=true sets invoice_status=pending automatically (boot method, lines 76–85)  
✓ Deactivation logic: requires_invoice=false resets invoice_status to not_required, invoice_folio=null, invoiced_at=null (boot method, lines 86–95)  
✓ Endpoint PATCH /app/reservations/{reservation}/invoice exists (ReservationController.updateInvoice(), line 193)  
✓ Endpoint correctly named: routes/web.php line 157–158: 'reservations.invoice.update'  
✓ FormRequest validation matches spec: requires_invoice required|boolean, invoice_status nullable|enum, invoice_folio nullable|string|max:60 (UpdateReservationInvoiceRequest lines 20–28)  
✓ Controller sets invoiced_at = now() when marking invoiced (ReservationController line 198), clears when pending (line 202)  
✓ Filtering works at database level in controller query builder (line 76)  
✓ Permissions enforced: access_front_desk middleware means housekeeping gets 403 (test passes)  
✓ Multi-tenant isolation via BelongsToHotel trait and global scope (test verifies hotel_a cannot modify hotel_b, passes)  
✓ All PHP files have declare(strict_types=1) and proper type hints  
✓ Language strings for invoice_status translated correctly in lang/es_MX/enums.php  
✓ All 8 tests pass with 25 assertions covering:  
  - RFC normalization (uppercase, trim, no spaces)  
  - requires_invoice state transition to pending  
  - PATCH /app/reservations/{reservation}/invoice folio and timestamp assignment  
  - Deactivation reset logic  
  - invoice_status filtering with multi-tenant isolation  
  - Housekeeping permission blocking (403)  
  - Multi-hotel isolation (owner_a cannot modify reservations of hotel_b)  
  - ReservationResource serialization includes invoice and guest fiscal data  
✓ Migrations use `Schema::hasColumn()` guards to prevent duplicate-column errors  
✓ Migrations correctly add columns with appropriate types and indexes  

---

## Test Results
```
Test Results: 8 passed, 25 assertions
Tests/Feature/ReservationInvoicingTest.php:
  ✓ guest_fiscal_data_normalization_uppercase_and_trim_rfc
  ✓ activate_requires_invoice_automatically_sets_status_to_pending
  ✓ patch_invoice_endpoint_marks_reservation_as_invoiced_with_folio_and_timestamp
  ✓ deactivate_requires_invoice_resets_status_folio_and_timestamp
  ✓ invoice_status_pending_filter_returns_only_pending_reservations_of_current_hotel
  ✓ housekeeping_role_gets_forbidden_on_invoice_endpoint
  ✓ multi_tenant_isolation_hotel_a_cannot_modify_hotel_b_invoices
  ✓ reservation_index_includes_invoice_and_guest_fiscal_data
```

---

## Recommendation

**Two straightforward updates required** to unblock production deployment:

1. Add fiscal field validation rules to StoreGuestRequest (5 optional nullable fields, max lengths match migrations)
2. Add fiscal fields to GuestResource.toArray() (5 simple field references)

These are minimal data-layer/response-layer updates; no business logic or test changes needed. After these corrections, the entire invoicing control feature will be production-ready and all tests will continue to pass.

The implementation demonstrates strong adherence to Laravel patterns, proper multi-tenant isolation, correct state machine logic, and comprehensive test coverage.

