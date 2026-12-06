# Invoicing Control Feature Review – Second Pass

## Summary
This is a follow-up review of the invoicing control feature. The previous review identified four critical blockers preventing end-to-end functionality. After re-examination, one blocker has been fixed (ReservationResource now includes invoice and guest fiscal fields), but three blockers remain unfixed:

1. StoreGuestRequest missing fiscal field validation rules
2. GuestResource missing fiscal fields in serialization
3. ReservationController not passing InvoiceStatus::options() to view

The core business logic, enum, migrations, models, controller endpoint, routes, and test suite are well-implemented and functional. The remaining issues are data-layer/response-layer problems that prevent the UI from rendering and persisting fiscal data.

## Verification Performed
- Examined git diff and current file states
- Confirmed ReservationResource.toArray() now includes 5 invoice fields and 5 guest fiscal fields
- Confirmed ReservationInvoicingTest.php passes all 8 tests (25 assertions) covering:
  - RFC normalization (uppercase, trim)
  - requires_invoice state transition
  - PATCH /app/reservations/{reservation}/invoice endpoint
  - Deactivation reset logic
  - invoice_status filtering with multi-tenant isolation
  - Housekeeping permission blocking (403)
  - Multi-hotel isolation
  - Resource serialization of invoice and guest data
- Verified enum, migrations, models, controller logic, routes, and permissions are correctly implemented
- Verified all PHP files have declare(strict_types=1) and proper type hints

## Blockers Remaining

### 1. Guest Fiscal Fields Not Accepted in Form Requests
**File:** `app/Http/Requests/App/StoreGuestRequest.php` (not modified)  
**Requirement:** "Permite guardar y actualizar los 5 campos fiscales opcionales en crear/editar huésped"  
**Issue:** The five fiscal columns (rfc, business_name, fiscal_zip_code, tax_regime, cfdi_use) are not in the validation rules of StoreGuestRequest or UpdateGuestRequest. These fields exist in the Guest model's $fillable array and in the migration, but form submission will reject them silently and they will not persist.  
**Evidence:**
- Guest model is fillable with fiscal fields (line 24-30 of Guest.php)
- Guest boot() normalizes RFC (line 60-71)
- Migrations add columns (2026_12_06_020000_add_fiscal_data_to_guests_table.php)
- StoreGuestRequest rules (line 32-46) do not include rfc, business_name, fiscal_zip_code, tax_regime, cfdi_use
- UpdateGuestRequest extends StoreGuestRequest, inheriting the gap

**Consequence:** Users cannot save guest fiscal data via the UI, breaking the invoicing workflow since guest identification is required for CFDI.

**Correction:** Add validation rules to StoreGuestRequest.rules():
```php
'rfc' => ['nullable', 'string', 'max:20'],
'business_name' => ['nullable', 'string', 'max:180'],
'fiscal_zip_code' => ['nullable', 'string', 'max:10'],
'tax_regime' => ['nullable', 'string', 'max:100'],
'cfdi_use' => ['nullable', 'string', 'max:100'],
```

---

### 2. GuestResource Missing Fiscal Fields
**File:** `app/Http/Resources/GuestResource.php` (not modified)  
**Requirement:** "Response includes guest fiscal data"  
**Issue:** GuestResource.toArray() does not include any of the five fiscal fields. While this resource is used in guest lists and guest details (GuestController line 42), when guest data is serialized for the frontend, fiscal data is omitted.  
**Evidence:**
- GuestResource.toArray() (line 18-33) includes phone, email, document_type, document_number, country, city but no fiscal fields
- Guest model has fiscal fields in $fillable (line 24-30)
- Migrations add fiscal columns

**Consequence:** Fiscal data saved on a guest cannot be retrieved and displayed in the UI. Frontend forms cannot prepopulate fiscal fields when editing a guest.

**Correction:** Add to GuestResource.toArray() after line 33:
```php
'rfc' => $this->rfc,
'business_name' => $this->business_name,
'fiscal_zip_code' => $this->fiscal_zip_code,
'tax_regime' => $this->tax_regime,
'cfdi_use' => $this->cfdi_use,
```

---

### 3. Controller Not Passing InvoiceStatus Options to View
**File:** `app/Http/Controllers/App/ReservationController.php`, index() method (modified but incomplete)  
**Requirement:** "GET /app/reservations supports ?invoice_status query filtering"  
**Issue:** The index() method extracts invoice_status filter (line 57), filters by it (line 76), and passes the filter value to view (line 123 in filters array), but does NOT pass InvoiceStatus::options() to the view. All other enum options are passed (ReservationStatus::options(), ReservationSource::options(), PaymentMethod::options(), etc. at lines 110-114), but InvoiceStatus::options() is missing.  
**Evidence:**
- Line 57: `$invoiceStatus = InvoiceStatus::tryFrom((string) $request->query('invoice_status', ''));`
- Line 76: Filter applied correctly
- Lines 110-114: Other options passed: 'statuses', 'sources', 'paymentMethods', 'chargeCategories', 'paymentTypes'
- No 'invoiceStatuses' in the return array
- Lines 115-122: filters array correctly includes invoice_status value but no options array

**Consequence:** Frontend cannot render invoice_status filter options in a dropdown or select, breaking the UI for filtering reservations by invoicing status.

**Correction:** Add after line 114 in the return array:
```php
'invoiceStatuses' => InvoiceStatus::options(),
```

---

## Passes (Well-Implemented)

✓ InvoiceStatus enum with NotRequired, Pending, Invoiced cases  
✓ label() and color() methods follow ReservationStatus pattern  
✓ options() static method provides array for frontend select/chips  
✓ Guest model $fillable includes fiscal fields  
✓ RFC normalization in Guest boot() (uppercase, trim, no spaces)  
✓ Reservation model $fillable includes invoice fields  
✓ Reservation $casts properly cast invoice_status to enum  
✓ State transition logic: requires_invoice=true sets invoice_status=pending automatically  
✓ Deactivation logic: requires_invoice=false resets all invoice fields to default/null  
✓ Endpoint PATCH /app/reservations/{reservation}/invoice exists and is correctly named  
✓ FormRequest validation rules match spec (requires_invoice required|boolean, invoice_status nullable|enum, invoice_folio nullable|string|max:60)  
✓ Controller sets invoiced_at = now() when marking invoiced (if null), clears when pending  
✓ Filtering works at database level in controller query builder  
✓ Permissions enforced: access_front_desk middleware means housekeeping gets 403  
✓ Multi-tenant isolation via BelongsToHotel trait ensures global scope filtering  
✓ All PHP files have declare(strict_types=1) and proper type hints  
✓ Language strings for invoice_status translated correctly in lang/es_MX/enums.php  
✓ All 8 tests pass with 25 assertions  
✓ Tests cover RFC normalization, state transitions, filtering, permissions, multi-tenant isolation, and resource serialization  
✓ Route properly configured inside access_front_desk group  
✓ ReservationResource now correctly serializes invoice and guest fiscal fields  

---

## Recommendation

**Three separate updates are required** before this feature can be approved. Each is straightforward and involves only adding missing fields:

1. Add fiscal field validation rules to StoreGuestRequest (5 optional nullable fields)
2. Add fiscal fields to GuestResource.toArray() (5 fields)
3. Pass InvoiceStatus::options() to the index view in ReservationController

These are data-layer/response-layer updates only; no business logic or test changes needed. After these corrections, the entire invoicing control feature will be production-ready.

</content>
</invoke>