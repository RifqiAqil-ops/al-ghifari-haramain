<?php

namespace Tests\Feature;

use App\Models\Hotel;
use App\Models\HotelCustomer;
use App\Models\HotelInvoice;
use App\Models\HotelInvoiceItem;
use App\Models\HotelRoomType;
use App\Models\User;
use App\Services\Hotel\Contracts\ExchangeRateProviderInterface;
use App\Services\Hotel\ExchangeRateService;
use Database\Seeders\RoleAndPermissionSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HotelMultiRoomInvoiceTest extends TestCase
{
    use RefreshDatabase;

    protected User $superAdmin;
    protected Hotel $hotelA;
    protected Hotel $hotelB;
    protected HotelRoomType $quadRoom;
    protected HotelRoomType $queenRoom;
    protected HotelRoomType $tripleRoom;
    protected HotelRoomType $doubleRoom;
    protected HotelRoomType $otherHotelRoom;
    protected HotelCustomer $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleAndPermissionSeeder::class);
        $this->seed(UserSeeder::class);

        $this->superAdmin = User::where('email', 'superadmin@alghifari.com')->firstOrFail();

        $this->hotelA = Hotel::create([
            'code' => 'HTL-MAK-101',
            'name' => 'Hotel Syahadah Makkah',
            'city' => 'Makkah',
            'country' => 'Saudi Arabia',
        ]);

        $this->hotelB = Hotel::create([
            'code' => 'HTL-MAD-102',
            'name' => 'Hotel Anwar Madinah',
            'city' => 'Madinah',
            'country' => 'Saudi Arabia',
        ]);

        $this->quadRoom = $this->hotelA->roomTypes()->create([
            'name' => 'Quad',
            'max_occupancy' => 4,
            'default_purchase_rate' => 400.00,
            'default_selling_rate' => 500.00,
            'currency' => 'SAR',
        ]);

        $this->queenRoom = $this->hotelA->roomTypes()->create([
            'name' => 'Queen',
            'max_occupancy' => 2,
            'default_purchase_rate' => 600.00,
            'default_selling_rate' => 750.00,
            'currency' => 'SAR',
        ]);

        $this->tripleRoom = $this->hotelA->roomTypes()->create([
            'name' => 'Triple',
            'max_occupancy' => 3,
            'default_purchase_rate' => 500.00,
            'default_selling_rate' => 650.00,
            'currency' => 'SAR',
        ]);

        $this->doubleRoom = $this->hotelA->roomTypes()->create([
            'name' => 'Double',
            'max_occupancy' => 2,
            'default_purchase_rate' => 700.00,
            'default_selling_rate' => 850.00,
            'currency' => 'SAR',
        ]);

        $this->otherHotelRoom = $this->hotelB->roomTypes()->create([
            'name' => 'Suite Madinah',
            'max_occupancy' => 2,
            'default_purchase_rate' => 900.00,
            'default_selling_rate' => 1100.00,
            'currency' => 'SAR',
        ]);

        $this->customer = HotelCustomer::create([
            'customer_code' => 'CUST-MULTI-01',
            'name' => 'Syahadah Tour',
            'company_name' => 'PT Syahadah Haramain',
            'customer_type' => 'travel_agency',
            'payment_terms_days' => 14,
        ]);

        $this->app->bind(ExchangeRateProviderInterface::class, function () {
            return new class implements ExchangeRateProviderInterface {
                public function getProviderName(): string { return 'MockOpenAccess'; }
                public function isAvailable(): bool { return true; }
                public function getRate(string $baseCurrency = 'SAR', string $targetCurrency = 'IDR'): array {
                    return [
                        'rate' => 4850.0000,
                        'provider' => 'MockOpenAccess',
                        'timestamp' => now()->toIso8601String(),
                        'status' => 'daily_stable',
                        'is_fallback' => false,
                    ];
                }
            };
        });
        $this->app->bind(ExchangeRateService::class, function ($app) {
            return new ExchangeRateService($app->make(ExchangeRateProviderInterface::class));
        });
    }

    public function test_invoice_with_single_room_type(): void
    {
        $this->actingAs($this->superAdmin);

        $res = $this->post(route('hotel.reservations.store'), [
            'customer_id' => $this->customer->id,
            'business_model' => 'reseller',
            'check_in_date' => '2026-12-01',
            'check_out_date' => '2026-12-05', // 4 nights
            'generate_invoice' => 1,
            'items' => [
                [
                    'hotel_id' => $this->hotelA->id,
                    'room_type_id' => $this->quadRoom->id,
                    'room_quantity' => 3,
                    'number_of_nights' => 4,
                    'purchase_rate_per_night_sar' => 400,
                    'selling_rate_per_night_sar' => 500, // 3 * 4 * 500 = 6000 SAR
                ],
            ],
        ]);

        $res->assertRedirect();
        $invoice = HotelInvoice::firstOrFail();
        $this->assertEquals(1, $invoice->items()->count());
        $this->assertEquals(6000.00, (float) $invoice->total_amount_sar);
        $this->assertEquals(29100000.00, (float) $invoice->total_amount_idr);
    }

    public function test_invoice_with_two_room_types_quad_and_queen(): void
    {
        $this->actingAs($this->superAdmin);

        // Quad 5 * 4 nights * 500 = 10,000 SAR
        // Queen 2 * 4 nights * 750 = 6,000 SAR
        // Total = 16,000 SAR
        $this->post(route('hotel.reservations.store'), [
            'customer_id' => $this->customer->id,
            'business_model' => 'reseller',
            'check_in_date' => '2026-12-01',
            'check_out_date' => '2026-12-05',
            'generate_invoice' => 1,
            'items' => [
                [
                    'hotel_id' => $this->hotelA->id,
                    'room_type_id' => $this->quadRoom->id,
                    'room_quantity' => 5,
                    'number_of_nights' => 4,
                    'selling_rate_per_night_sar' => 500,
                ],
                [
                    'hotel_id' => $this->hotelA->id,
                    'room_type_id' => $this->queenRoom->id,
                    'room_quantity' => 2,
                    'number_of_nights' => 4,
                    'selling_rate_per_night_sar' => 750,
                ],
            ],
        ])->assertRedirect();

        $invoice = HotelInvoice::with('items')->firstOrFail();
        $this->assertEquals(2, $invoice->items->count());
        $this->assertEquals(16000.00, (float) $invoice->total_amount_sar);

        // Master room price changes later -> old invoice snapshot must NOT change
        $this->quadRoom->update(['default_selling_rate' => 999.00, 'name' => 'Quad Renamed']);
        $invoice->refresh();
        $this->assertEquals(16000.00, (float) $invoice->total_amount_sar);
        $this->assertEquals('Quad', $invoice->items->first()->room_type_name);
    }

    public function test_invoice_with_four_room_types_and_ignores_client_subtotal_manipulation(): void
    {
        $this->actingAs($this->superAdmin);

        // Quad: 5 * 3 * 500 = 7500
        // Queen: 2 * 3 * 750 = 4500
        // Triple: 3 * 3 * 650 = 5850
        // Double: 1 * 3 * 850 = 2550
        // Total = 20,400 SAR
        $this->post(route('hotel.reservations.store'), [
            'customer_id' => $this->customer->id,
            'business_model' => 'reseller',
            'check_in_date' => '2026-12-01',
            'check_out_date' => '2026-12-04',
            'generate_invoice' => 1,
            'items' => [
                ['hotel_id' => $this->hotelA->id, 'room_type_id' => $this->quadRoom->id, 'room_quantity' => 5, 'number_of_nights' => 3, 'selling_rate_per_night_sar' => 500, 'subtotal_sar' => 1],
                ['hotel_id' => $this->hotelA->id, 'room_type_id' => $this->queenRoom->id, 'room_quantity' => 2, 'number_of_nights' => 3, 'selling_rate_per_night_sar' => 750, 'subtotal_sar' => 1],
                ['hotel_id' => $this->hotelA->id, 'room_type_id' => $this->tripleRoom->id, 'room_quantity' => 3, 'number_of_nights' => 3, 'selling_rate_per_night_sar' => 650],
                ['hotel_id' => $this->hotelA->id, 'room_type_id' => $this->doubleRoom->id, 'room_quantity' => 1, 'number_of_nights' => 3, 'selling_rate_per_night_sar' => 850],
            ],
        ])->assertRedirect();

        $invoice = HotelInvoice::with('items')->firstOrFail();
        $this->assertEquals(4, $invoice->items->count());
        $this->assertEquals(20400.00, (float) $invoice->total_amount_sar);
        $this->assertEquals(98940000.00, (float) $invoice->total_amount_idr);

        // Verify detail, index, print, and report views display all 4 room types
        $this->get(route('hotel.invoices.show', $invoice))
            ->assertStatus(200)
            ->assertSee('Quad')
            ->assertSee('Queen')
            ->assertSee('Triple')
            ->assertSee('Double')
            ->assertSee('SAR 20.400,00');

        $this->get(route('hotel.invoices.print', $invoice))
            ->assertStatus(200)
            ->assertSee('Quad')
            ->assertSee('Queen')
            ->assertSee('Triple')
            ->assertSee('Double');

        $this->get(route('hotel.invoices.index'))
            ->assertStatus(200)
            ->assertSee('Quad')
            ->assertSee('Double');

        $this->get(route('hotel.reports.index'))
            ->assertStatus(200)
            ->assertSee('Quad')
            ->assertSee('Queen');
    }

    public function test_edit_and_delete_invoice_items_and_mixed_payments(): void
    {
        $this->actingAs($this->superAdmin);

        $this->post(route('hotel.reservations.store'), [
            'customer_id' => $this->customer->id,
            'business_model' => 'reseller',
            'check_in_date' => '2026-12-01',
            'check_out_date' => '2026-12-03', // 2 nights
            'generate_invoice' => 1,
            'items' => [
                ['hotel_id' => $this->hotelA->id, 'room_type_id' => $this->quadRoom->id, 'room_quantity' => 2, 'number_of_nights' => 2, 'selling_rate_per_night_sar' => 500], // 2000
                ['hotel_id' => $this->hotelA->id, 'room_type_id' => $this->queenRoom->id, 'room_quantity' => 1, 'number_of_nights' => 2, 'selling_rate_per_night_sar' => 750], // 1500
            ],
        ])->assertRedirect();

        $invoice = HotelInvoice::firstOrFail();
        $originalSnapshot = (float) $invoice->exchange_rate_snapshot;

        // Open edit page
        $this->get(route('hotel.invoices.edit', $invoice))
            ->assertStatus(200)
            ->assertSee('Edit Rincian Kamar');

        // Edit invoice: remove Queen, keep Quad (qty 4) + add Triple (qty 2), + additional charge 200 - discount 100
        // Quad: 4 * 2 * 500 = 4000; Triple: 2 * 2 * 650 = 2600; Subtotal = 6600; Total = 6600 - 100 + 200 = 6700 SAR
        $this->put(route('hotel.invoices.update', $invoice), [
            'discount_amount' => 100,
            'additional_charges' => 200,
            'notes' => 'Revisi kamar kloter',
            'items' => [
                ['hotel_id' => $this->hotelA->id, 'room_type_id' => $this->quadRoom->id, 'room_quantity' => 4, 'number_of_nights' => 2, 'rate_per_night_sar' => 500],
                ['hotel_id' => $this->hotelA->id, 'room_type_id' => $this->tripleRoom->id, 'room_quantity' => 2, 'number_of_nights' => 2, 'rate_per_night_sar' => 650],
            ],
        ])->assertRedirect(route('hotel.invoices.show', $invoice));

        $invoice->refresh();
        $this->assertEquals(2, $invoice->items()->count());
        $this->assertEquals(6700.00, (float) $invoice->total_amount_sar);
        // Historical exchange rate snapshot must remain untouched
        $this->assertEquals($originalSnapshot, (float) $invoice->exchange_rate_snapshot);

        // Partial SAR payment (2700 SAR)
        $this->post(route('hotel.invoices.payments.store', $invoice), [
            'payment_currency' => 'SAR',
            'payment_amount' => 2700,
            'payment_exchange_rate' => 4850,
            'payment_date' => '2026-11-30',
            'payment_type' => 'dp',
            'payment_method' => 'cash_riyal',
        ])->assertRedirect(route('hotel.invoices.show', $invoice));

        $invoice->refresh();
        $this->assertEquals(2700.00, (float) $invoice->paid_amount_sar);
        $this->assertEquals(4000.00, (float) $invoice->remaining_amount_sar);
        $this->assertEquals('sebagian', $invoice->status);

        // Full settlement in IDR (4000 SAR * 4900 = 19,600,000 IDR)
        $this->post(route('hotel.invoices.payments.store', $invoice), [
            'payment_currency' => 'IDR',
            'payment_amount' => 19600000,
            'payment_exchange_rate' => 4900,
            'payment_date' => '2026-11-30',
            'payment_type' => 'pelunasan',
            'payment_method' => 'transfer',
        ])->assertRedirect(route('hotel.invoices.show', $invoice));

        $invoice->refresh();
        $this->assertEquals(6700.00, (float) $invoice->paid_amount_sar);
        $this->assertEquals(0.00, (float) $invoice->remaining_amount_sar);
        $this->assertEquals('lunas', $invoice->status);
    }

    public function test_legacy_invoice_without_room_type_id_continues_to_work(): void
    {
        $this->actingAs($this->superAdmin);

        $reservation = \App\Models\HotelReservation::create([
            'reservation_number' => 'RES-LEGACY-01',
            'customer_id' => $this->customer->id,
            'business_model' => 'reseller',
            'booking_date' => '2026-11-20',
            'check_in_date' => '2026-12-01',
            'check_out_date' => '2026-12-04',
            'total_nights' => 3,
            'total_rooms' => 2,
            'total_selling_price_sar' => 3000.00,
            'exchange_rate_snapshot' => 4200.00,
            'total_selling_price_idr' => 12600000.00,
            'status' => 'pending',
            'payment_status' => 'belum_bayar',
        ]);

        $legacyInvoice = HotelInvoice::create([
            'invoice_number' => 'INV-LEGACY-01',
            'reservation_id' => $reservation->id,
            'customer_id' => $this->customer->id,
            'invoice_date' => '2026-11-20',
            'due_date' => '2026-12-01',
            'currency' => 'SAR',
            'subtotal_amount' => 3000.00,
            'total_amount_sar' => 3000.00,
            'exchange_rate_snapshot' => 4200.00,
            'total_amount_idr' => 12600000.00,
            'paid_amount_sar' => 0,
            'remaining_amount_sar' => 3000.00,
            'paid_amount_idr' => 0,
            'remaining_amount_idr' => 12600000.00,
            'status' => 'issued',
        ]);

        HotelInvoiceItem::create([
            'invoice_id' => $legacyInvoice->id,
            'hotel_id' => $this->hotelA->id,
            'room_type_id' => null, // Legacy record without room_type_id
            'hotel_name' => 'Hotel Syahadah Makkah',
            'room_type_name' => 'Legacy Quint',
            'check_in' => '2026-12-01',
            'check_out' => '2026-12-04',
            'number_of_nights' => 3,
            'room_quantity' => 2,
            'room_nights' => 6,
            'rate_per_night_sar' => 500.00,
            'subtotal_sar' => 3000.00,
            'subtotal_idr' => 12600000.00,
        ]);

        $this->get(route('hotel.invoices.show', $legacyInvoice))
            ->assertStatus(200)
            ->assertSee('Legacy Quint')
            ->assertSee('SAR 3.000,00');

        $this->get(route('hotel.invoices.print', $legacyInvoice))
            ->assertStatus(200)
            ->assertSee('Legacy Quint');

        $this->post(route('hotel.invoices.payments.store', $legacyInvoice), [
            'payment_currency' => 'SAR',
            'payment_amount' => 3000.00,
            'payment_exchange_rate' => 4200.00,
            'payment_date' => '2026-11-30',
            'payment_type' => 'pelunasan',
            'payment_method' => 'cash_riyal',
        ])->assertRedirect(route('hotel.invoices.show', $legacyInvoice));

        $legacyInvoice->refresh();
        $this->assertEquals('lunas', $legacyInvoice->status);
    }

    public function test_validation_blocks_invalid_items_and_mismatched_hotel_room_types(): void
    {
        $this->actingAs($this->superAdmin);

        // 1. Mismatched room_type_id (belongs to Hotel B) with Hotel A
        $resMismatch = $this->post(route('hotel.reservations.store'), [
            'customer_id' => $this->customer->id,
            'business_model' => 'reseller',
            'check_in_date' => '2026-12-01',
            'check_out_date' => '2026-12-04',
            'items' => [
                ['hotel_id' => $this->hotelA->id, 'room_type_id' => $this->otherHotelRoom->id, 'room_quantity' => 1, 'selling_rate_per_night_sar' => 500],
            ],
        ]);
        $resMismatch->assertSessionHasErrors('items.0.room_type_id');

        // 2. Empty items / zero qty / negative price
        $resEmpty = $this->post(route('hotel.reservations.store'), [
            'customer_id' => $this->customer->id,
            'business_model' => 'reseller',
            'check_in_date' => '2026-12-01',
            'check_out_date' => '2026-12-04',
            'items' => [],
        ]);
        $resEmpty->assertSessionHasErrors('items');

        $resNeg = $this->post(route('hotel.reservations.store'), [
            'customer_id' => $this->customer->id,
            'business_model' => 'reseller',
            'check_in_date' => '2026-12-01',
            'check_out_date' => '2026-12-04',
            'items' => [
                ['hotel_id' => $this->hotelA->id, 'room_type_id' => $this->quadRoom->id, 'room_quantity' => 0, 'selling_rate_per_night_sar' => -100],
            ],
        ]);
        $resNeg->assertSessionHasErrors(['items.0.room_quantity', 'items.0.selling_rate_per_night_sar']);
    }
}
