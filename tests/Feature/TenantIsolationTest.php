<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Concerns\BelongsToHotel;
use App\Models\Hotel;
use App\Models\User;
use App\Rules\TenantRule;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use LogicException;
use Tests\TestCase;

/**
 * Exercises BelongsToHotel and TenantRule against a temporary business table.
 */
class TenantIsolationTest extends TestCase
{
    use RefreshDatabase;

    private User $userA;

    private User $userB;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('tenant_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hotel_id')->index()->constrained('hotels');
            $table->string('body');
            $table->timestamps();
        });

        $this->userA = User::factory()->for(Hotel::factory())->create();
        $this->userB = User::factory()->for(Hotel::factory())->create();
    }

    public function test_hotel_id_is_assigned_automatically_from_the_authenticated_user(): void
    {
        $this->actingAs($this->userA);

        $note = TenantNote::create(['body' => 'Nota del hotel A']);

        $this->assertSame($this->userA->hotel_id, $note->hotel_id);
        $this->assertDatabaseHas('tenant_notes', ['id' => $note->id, 'hotel_id' => $this->userA->hotel_id]);
    }

    public function test_hotel_id_sent_in_the_payload_is_ignored(): void
    {
        $this->actingAs($this->userA);

        $note = TenantNote::create(['body' => 'Intento de fuga', 'hotel_id' => $this->userB->hotel_id]);

        $this->assertSame($this->userA->hotel_id, $note->hotel_id);
    }

    public function test_an_explicit_hotel_id_is_kept_when_set_outside_of_mass_assignment(): void
    {
        $this->actingAs($this->userA);

        $note = new TenantNote(['body' => 'Creada por un seeder']);
        $note->hotel_id = $this->userB->hotel_id;
        $note->save();

        $this->assertSame($this->userB->hotel_id, $note->hotel_id);
    }

    public function test_records_of_another_hotel_are_invisible(): void
    {
        $this->actingAs($this->userA);
        $noteOfA = TenantNote::create(['body' => 'Nota del hotel A']);

        $this->actingAs($this->userB);

        $this->assertCount(0, TenantNote::all());
        $this->assertSame(0, TenantNote::count());
        $this->assertNull(TenantNote::find($noteOfA->id));
        $this->assertNull(TenantNote::query()->first());
        $this->assertFalse(TenantNote::query()->whereKey($noteOfA->id)->exists());
    }

    public function test_a_hotel_cannot_update_or_delete_records_of_another_hotel(): void
    {
        $this->actingAs($this->userA);
        $noteOfA = TenantNote::create(['body' => 'Original']);

        $this->actingAs($this->userB);

        $this->assertSame(0, TenantNote::query()->whereKey($noteOfA->id)->update(['body' => 'Hackeada']));
        $this->assertSame(0, TenantNote::query()->whereKey($noteOfA->id)->delete());

        $this->assertDatabaseHas('tenant_notes', ['id' => $noteOfA->id, 'body' => 'Original']);
    }

    public function test_each_hotel_only_sees_its_own_records(): void
    {
        $this->actingAs($this->userA);
        TenantNote::create(['body' => 'A1']);
        TenantNote::create(['body' => 'A2']);

        $this->actingAs($this->userB);
        TenantNote::create(['body' => 'B1']);

        $this->assertSame(['B1'], TenantNote::pluck('body')->all());

        $this->actingAs($this->userA);

        $this->assertEqualsCanonicalizing(['A1', 'A2'], TenantNote::pluck('body')->all());
    }

    public function test_the_scope_is_not_applied_to_users_without_hotel(): void
    {
        $this->actingAs($this->userA);
        TenantNote::create(['body' => 'A1']);

        $this->actingAs($this->userB);
        TenantNote::create(['body' => 'B1']);

        $this->actingAs(User::factory()->withoutHotel()->create());

        $this->assertSame(2, TenantNote::count());
    }

    public function test_hotel_relation_returns_the_owning_hotel(): void
    {
        $this->actingAs($this->userA);

        $note = TenantNote::create(['body' => 'Nota']);

        $this->assertTrue($note->hotel->is($this->userA->hotel));
    }

    public function test_tenant_unique_rule_only_considers_records_of_the_current_hotel(): void
    {
        $this->actingAs($this->userA);
        TenantNote::create(['body' => 'Folio 1']);

        $rules = ['body' => [TenantRule::unique('tenant_notes', 'body')]];

        $this->assertTrue(Validator::make(['body' => 'Folio 1'], $rules)->fails());

        $this->actingAs($this->userB);

        $rules = ['body' => [TenantRule::unique('tenant_notes', 'body')]];

        $this->assertFalse(Validator::make(['body' => 'Folio 1'], $rules)->fails());
    }

    public function test_tenant_exists_rule_does_not_find_records_of_another_hotel(): void
    {
        $this->actingAs($this->userA);
        $noteOfA = TenantNote::create(['body' => 'Nota']);

        $this->assertFalse(
            Validator::make(['note_id' => $noteOfA->id], ['note_id' => [TenantRule::exists('tenant_notes', 'id')]])->fails(),
        );

        $this->actingAs($this->userB);

        $this->assertTrue(
            Validator::make(['note_id' => $noteOfA->id], ['note_id' => [TenantRule::exists('tenant_notes', 'id')]])->fails(),
        );
    }

    public function test_tenant_rules_require_an_authenticated_hotel_user(): void
    {
        $this->expectException(LogicException::class);

        TenantRule::unique('tenant_notes', 'body');
    }

    public function test_user_helpers_report_hotel_membership(): void
    {
        $this->assertTrue($this->userA->belongsToHotel($this->userA->hotel_id));
        $this->assertFalse($this->userA->belongsToHotel($this->userB->hotel_id));
        $this->assertFalse(User::factory()->withoutHotel()->create()->belongsToHotel($this->userA->hotel_id));
    }
}

class TenantNote extends Model
{
    use BelongsToHotel;

    protected $table = 'tenant_notes';

    protected $fillable = ['body'];
}
