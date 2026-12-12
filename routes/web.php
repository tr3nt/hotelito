<?php

declare(strict_types=1);

use App\Http\Controllers\Admin\AdminDashboardController;
use App\Http\Controllers\Admin\HotelController as AdminHotelController;
use App\Http\Controllers\App\AiReceptionistController;
use App\Http\Controllers\App\BalanceController;
use App\Http\Controllers\App\CashShiftsController;
use App\Http\Controllers\App\CfdiInvoiceController;
use App\Http\Controllers\App\CfdiPdfController;
use App\Http\Controllers\App\DashboardController;
use App\Http\Controllers\App\ExpenseController;
use App\Http\Controllers\App\ExternalBookingNotificationsController;
use App\Http\Controllers\App\GuestController;
use App\Http\Controllers\App\HotelLogoController;
use App\Http\Controllers\App\HotelSettingsController;
use App\Http\Controllers\App\HousekeepingController;
use App\Http\Controllers\App\HousekeepingMinibarController;
use App\Http\Controllers\App\PaymentController;
use App\Http\Controllers\App\PublicApiSettingsController;
use App\Http\Controllers\App\ReservationChargeController;
use App\Http\Controllers\App\ReservationController;
use App\Http\Controllers\App\RoomController;
use App\Http\Controllers\App\RoomTypeController;
use App\Http\Controllers\App\SeasonalRateController;
use App\Http\Controllers\App\SpaceBookingController;
use App\Http\Controllers\App\SpaceBookingPaymentController;
use App\Http\Controllers\App\SpaceController;
use App\Http\Controllers\App\SpaceTypeController;
use App\Http\Controllers\App\StaffController;
use App\Http\Controllers\App\StaffPaymentController;
use App\Http\Controllers\App\SupplyController;
use App\Http\Controllers\App\TeamController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\Webhooks\TelegramWebhookController;
use App\Http\Controllers\Webhooks\WhatsAppWebhookController;
use App\Http\Middleware\EnsureUserHasActiveHotel;
use App\Http\Middleware\EnsureUserIsSuperadmin;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

// Public site and authentication.
Route::inertia('/', 'Landing')->name('landing');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])->name('login.store');

    // Password recovery by email.
    Route::get('/forgot-password', [PasswordResetLinkController::class, 'create'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetLinkController::class, 'store'])
        ->middleware('throttle:6,1')
        ->name('password.email');
    Route::get('/reset-password/{token}', [NewPasswordController::class, 'create'])->name('password.reset');
    Route::post('/reset-password', [NewPasswordController::class, 'store'])
        ->middleware('throttle:6,1')
        ->name('password.store');
});

Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])
    ->middleware('auth')
    ->name('logout');

// Public webhooks of external services. No session and no CSRF token: WhatsApp Cloud API (Meta) proves
// itself with the verify token and with the HMAC signature of every notification.
Route::get('/webhooks/whatsapp', [WhatsAppWebhookController::class, 'verify'])->name('webhooks.whatsapp.verify');
Route::post('/webhooks/whatsapp', [WhatsAppWebhookController::class, 'receive'])->name('webhooks.whatsapp.receive');
// Telegram: one bot per hotel. Telegram sends the hotel's secret in a header, which the controller checks.
Route::post('/webhooks/telegram/{hotel}', [TelegramWebhookController::class, 'receive'])->whereNumber('hotel')->name('webhooks.telegram.receive');

// User is not tenant-scoped (the auth guard loads it itself), so team members are scoped here:
// `{member}` only resolves to users of the authenticated user's own hotel, anything else is a 404.
Route::bind('member', function (string $value): User {
    $hotelId = Auth::user()?->hotel_id ?? abort(404);

    return User::query()->where('hotel_id', $hotelId)->findOrFail($value);
});

// Hotel panel. The tenant is resolved from the authenticated user's session.
// Permissions come from the role matrix in App\Enums\UserRole: each `can:` below is a gate of the same name.
// Everything except the cleaning board needs `access_front_desk`, so housekeeping staff get a 403 anywhere else.
Route::prefix('app')
    ->name('app.')
    ->middleware(['auth', EnsureUserHasActiveHotel::class])
    ->group(function () {
        // Each user lands on the section that belongs to their role.
        Route::get('/', fn (Request $request) => redirect()->route($request->user()->homeRoute()));

        // Cleaning board and supplies: every role but accounting (`access_housekeeping_board`). It is the only section
        // housekeeping staff can use.
        Route::middleware('can:access_housekeeping_board')->group(function () {
            Route::get('/housekeeping', [HousekeepingController::class, 'index'])->name('housekeeping.index');
            Route::patch('/housekeeping/rooms/{room}', [HousekeepingController::class, 'update'])->name('housekeeping.rooms.update');
            // Minibar consumption reported from the cleaning board.
            Route::post('/housekeeping/rooms/{room}/minibar', [HousekeepingMinibarController::class, 'store'])
                ->name('housekeeping.rooms.minibar.store');
            // Supplies: everyone reports the traffic light; only who manages supplies edits the catalog.
            Route::patch('/supplies/{supply}/status', [SupplyController::class, 'updateStatus'])->name('supplies.status.update');
            Route::middleware('can:manage_supplies')->prefix('supplies')->name('supplies.')->group(function () {
                Route::post('/', [SupplyController::class, 'store'])->name('store');
                Route::put('/{supply}', [SupplyController::class, 'update'])->name('update');
                Route::delete('/{supply}', [SupplyController::class, 'destroy'])->name('destroy');
            });
        });
        // Invoices (CFDI): income for who can open the module, expense and deleting for who manages invoices. The quick
        // converter does not keep anything. Accounting works only here.
        Route::middleware('can:access_invoices')->group(function () {
            Route::get('/invoices', [CfdiInvoiceController::class, 'index'])->name('invoices.index');
            Route::post('/invoices', [CfdiInvoiceController::class, 'store'])->name('invoices.store');
            Route::get('/invoices/{cfdiInvoice}/xml', [CfdiInvoiceController::class, 'downloadXml'])->name('invoices.download-xml');
            Route::get('/invoices/{cfdiInvoice}/pdf', [CfdiInvoiceController::class, 'downloadPdf'])->name('invoices.download-pdf');
            Route::delete('/invoices/{cfdiInvoice}', [CfdiInvoiceController::class, 'destroy'])
                ->middleware('can:manage_invoices')
                ->name('invoices.destroy');
            // The converter used to be its own page: old links land on its tab.
            Route::get('/cfdi-pdf', [CfdiPdfController::class, 'index'])->name('cfdi-pdf.index');
            Route::post('/cfdi-pdf/preview', [CfdiPdfController::class, 'preview'])->name('cfdi-pdf.preview');
            Route::post('/cfdi-pdf/generate', [CfdiPdfController::class, 'generate'])->name('cfdi-pdf.generate');
        });
        Route::middleware('can:access_front_desk')->group(function () {
            Route::get('/dashboard', DashboardController::class)->name('dashboard');

            // Rooms and room types: everyone can look and change the cleaning status; only managers and owners edit them.
            Route::get('/room-types', [RoomTypeController::class, 'index'])->name('room-types.index');
            Route::get('/rooms', [RoomController::class, 'index'])->name('rooms.index');
            Route::patch('/rooms/{room}/status', [RoomController::class, 'updateStatus'])->name('rooms.status.update');
            Route::middleware('can:manage_rooms')->group(function () {
                Route::resource('room-types', RoomTypeController::class)
                    ->only(['store', 'update', 'destroy'])
                    ->parameters(['room-types' => 'roomType']);
                Route::resource('rooms', RoomController::class)
                    ->only(['store', 'update', 'destroy']);
            });

            // Spaces for events and their types: the catalog is for who manages rooms (owners and managers).
            Route::middleware('can:manage_rooms')->group(function () {
                Route::resource('space-types', SpaceTypeController::class)
                    ->only(['index', 'store', 'update', 'destroy'])
                    ->parameters(['space-types' => 'spaceType']);
                Route::resource('spaces', SpaceController::class)
                    ->only(['index', 'store', 'update', 'destroy']);
            });
            // Events in those spaces: front-desk work, open to every role that can access it.
            Route::get('/space-bookings/calendar', [SpaceBookingController::class, 'calendarData'])
                ->name('space-bookings.calendar');
            Route::patch('/space-bookings/{spaceBooking}/status', [SpaceBookingController::class, 'updateStatus'])
                ->name('space-bookings.status.update');
            Route::post('/space-bookings/{spaceBooking}/payments', [SpaceBookingPaymentController::class, 'store'])
                ->name('space-bookings.payments.store');
            Route::resource('space-bookings', SpaceBookingController::class)
                ->only(['index', 'store', 'update'])
                ->parameters(['space-bookings' => 'spaceBooking']);
            // Seasonal rates: everyone at the front desk can look; only who manages rooms changes them.
            Route::get('/seasonal-rates', [SeasonalRateController::class, 'index'])->name('seasonal-rates.index');
            Route::middleware('can:manage_rooms')->prefix('seasonal-rates')->name('seasonal-rates.')->group(function () {
                Route::post('/', [SeasonalRateController::class, 'store'])->name('store');
                Route::put('/{seasonalRate}', [SeasonalRateController::class, 'update'])->name('update');
                Route::patch('/{seasonalRate}/toggle-active', [SeasonalRateController::class, 'toggleActive'])->name('toggle-active');
                Route::delete('/{seasonalRate}', [SeasonalRateController::class, 'destroy'])->name('destroy');
            });

            // Guests: everyone creates and edits; only managers and owners delete.
            Route::get('/guests/search', [GuestController::class, 'search'])->name('guests.search');
            Route::get('/guests/{guest}/stays', [GuestController::class, 'stays'])->name('guests.stays');
            Route::resource('guests', GuestController::class)
                ->only(['index', 'store', 'update']);
            Route::delete('/guests/{guest}', [GuestController::class, 'destroy'])
                ->middleware('can:delete_guests')
                ->name('guests.destroy');

            // Reservations: front-desk work, open to every role.
            Route::get('/reservations/available-rooms', [ReservationController::class, 'availableRooms'])
                ->name('reservations.available-rooms');
            Route::patch('/reservations/{reservation}/status', [ReservationController::class, 'updateStatus'])
                ->name('reservations.status.update');
            Route::patch('/reservations/{reservation}/invoice', [ReservationController::class, 'updateInvoice'])
                ->name('reservations.invoice.update');
            Route::resource('reservations', ReservationController::class)
                ->only(['index', 'store', 'update']);

            // Consumptions and extras charged to the room: the front desk adds them, only who can delete payments removes them.
            Route::post('/reservations/{reservation}/charges', [ReservationChargeController::class, 'store'])
                ->name('reservations.charges.store');
            Route::delete('/reservations/{reservation}/charges/{charge}', [ReservationChargeController::class, 'destroy'])
                ->middleware('can:delete_payments')
                ->name('reservations.charges.destroy');

            // Payments: everyone records payments and sees the cash register. Refunds are checked in
            // StorePaymentRequest; deleting a payment needs its own permission.
            Route::get('/payments', [PaymentController::class, 'index'])->name('payments.index');
            Route::post('/reservations/{reservation}/payments', [PaymentController::class, 'store'])
                ->name('reservations.payments.store');
            Route::delete('/payments/{payment}', [PaymentController::class, 'destroy'])
                ->middleware('can:delete_payments')
                ->name('payments.destroy');

            // Cash shifts: everyone can open and close shifts for the hotel.
            Route::get('/cash-shifts', [CashShiftsController::class, 'index'])->name('cash-shifts.index');
            Route::post('/cash-shifts/open', [CashShiftsController::class, 'open'])->name('cash-shifts.open');
            Route::post('/cash-shifts/{cashShift}/close', [CashShiftsController::class, 'close'])->name('cash-shifts.close');

            // Polled by the panel to warn about bookings that arrive from the hotel's website or Telegram.
            Route::get('/notifications/external-bookings', [ExternalBookingNotificationsController::class, 'index'])
                ->middleware('throttle:60,1')
                ->name('notifications.external-bookings');

            // AI assistant (the team's internal assistant and the WhatsApp chats): front-desk work. Only owners edit the instructions the AI follows.
            Route::prefix('ai-receptionist')->name('ai-receptionist.')->group(function () {
                Route::get('/', [AiReceptionistController::class, 'index'])->name('index');
                // JSON endpoints of the floating assistant: chatting never reloads the page behind it.
                Route::prefix('widget')->name('widget.')->group(function () {
                    Route::get('/', [AiReceptionistController::class, 'widgetShow'])->name('show');
                    Route::post('/conversations', [AiReceptionistController::class, 'widgetStoreConversation'])->name('conversations.store');
                    Route::post('/messages', [AiReceptionistController::class, 'widgetStoreMessage'])->name('messages.store');
                });
                Route::post('/conversations', [AiReceptionistController::class, 'storeConversation'])->name('conversations.store');
                Route::post('/conversations/{conversation}/messages', [AiReceptionistController::class, 'storeMessage'])->name('messages.store');
                Route::patch('/conversations/{conversation}/close', [AiReceptionistController::class, 'close'])->name('conversations.close');
                Route::patch('/conversations/{conversation}/resume', [AiReceptionistController::class, 'resume'])->name('conversations.resume');
                Route::put('/whatsapp', [AiReceptionistController::class, 'updateWhatsApp'])
                    ->middleware('can:manage_settings')
                    ->name('whatsapp.update');
                Route::put('/telegram', [AiReceptionistController::class, 'updateTelegram'])
                    ->middleware('can:manage_settings')
                    ->name('telegram.update');
                Route::post('/telegram/sync-webhook', [AiReceptionistController::class, 'syncTelegramWebhook'])
                    ->middleware('can:manage_settings')
                    ->name('telegram.sync-webhook');
                Route::put('/instructions', [AiReceptionistController::class, 'updateInstructions'])
                    ->middleware('can:manage_settings')
                    ->name('instructions.update');
            });

            // Operating expenses and the monthly balance: owners and managers.
            Route::middleware('can:manage_expenses')->group(function () {
                Route::get('/expenses', [ExpenseController::class, 'index'])->name('expenses.index');
                Route::post('/expenses', [ExpenseController::class, 'store'])->name('expenses.store');
                Route::put('/expenses/{expense}', [ExpenseController::class, 'update'])->name('expenses.update');
                Route::delete('/expenses/{expense}', [ExpenseController::class, 'destroy'])->name('expenses.destroy');
                Route::get('/balance', [BalanceController::class, 'index'])->name('balance.index');
            });

            // Team: owners only.
            Route::middleware('can:manage_team')->prefix('team')->name('team.')->group(function () {
                Route::get('/', [TeamController::class, 'index'])->name('index');
                Route::post('/', [TeamController::class, 'store'])->name('store');
                Route::put('/{member}', [TeamController::class, 'update'])->name('update');
                Route::patch('/{member}/toggle-active', [TeamController::class, 'toggleActive'])->name('toggle-active');
            });

            // Hotel settings: owners only.
            Route::middleware('can:manage_settings')->prefix('settings')->name('settings.')->group(function () {
                Route::get('/', [HotelSettingsController::class, 'edit'])->name('edit');
                Route::put('/', [HotelSettingsController::class, 'update'])->name('update');
            });

            // Logo of the hotel: owners and managers.
            Route::middleware('can:manage_logo')->prefix('settings/logo')->name('settings.logo.')->group(function () {
                Route::post('/', [HotelLogoController::class, 'update'])->name('update');
                Route::delete('/', [HotelLogoController::class, 'destroy'])->name('destroy');
            });
            // Connection with the hotel's website (public API key and allowed origins): owners and managers.
            Route::middleware('can:manage_public_api')->prefix('settings/public-api')->name('settings.public-api.')->group(function () {
                Route::post('/generate-key', [PublicApiSettingsController::class, 'generateKey'])->name('generate-key');
                Route::patch('/', [PublicApiSettingsController::class, 'update'])->name('update');
            });
            // Staff, salaries and tips: owners and managers.
            Route::middleware('can:manage_staff')->prefix('staff')->name('staff.')->group(function () {
                Route::get('/', [StaffController::class, 'index'])->name('index');
                Route::post('/', [StaffController::class, 'store'])->name('store');
                Route::delete('/payments/{staffPayment}', [StaffPaymentController::class, 'destroy'])->name('payments.destroy');
                Route::put('/{employee}', [StaffController::class, 'update'])->name('update');
                Route::patch('/{employee}/toggle-active', [StaffController::class, 'toggleActive'])->name('toggle-active');
                Route::post('/{employee}/payments', [StaffPaymentController::class, 'store'])->name('payments.store');
            });
        });
    });

// Platform administration of the client hotels. Superadmins only; everybody else gets a 403.
Route::prefix('admin')
    ->name('admin.')
    ->middleware(['auth', EnsureUserIsSuperadmin::class])
    ->group(function () {
        Route::redirect('/', '/admin/dashboard');
        Route::get('/dashboard', AdminDashboardController::class)->name('dashboard');

        Route::get('/hotels', [AdminHotelController::class, 'index'])->name('hotels.index');
        Route::post('/hotels', [AdminHotelController::class, 'store'])->name('hotels.store');
        Route::put('/hotels/{hotel}', [AdminHotelController::class, 'update'])->name('hotels.update');
        Route::patch('/hotels/{hotel}/toggle-active', [AdminHotelController::class, 'toggleActive'])->name('hotels.toggle-active');
    });
