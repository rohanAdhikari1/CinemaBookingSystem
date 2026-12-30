<?php

use App\Actions\Hall\SaveHall;
use App\Enums\SeatType;
use App\Models\Booking;
use App\Models\BookingItem;
use App\Models\Cinema;
use App\Models\Hall;
use App\Models\Seat;
use App\Models\SeatReservation;
use App\Models\Showtime;
use App\Models\User;
use Livewire\Livewire;

/**
 * Draw a seating plan: S standard, P premium, R recliner, D sofa, B broken, dot for an aisle, dash for half a seat.
 * Seats of the given hall are reused in order, so a dropped or added letter removes or adds a seat at the end.
 *
 * @return list<array{section: string|null, seats: list<array{id: int|null, x: int, type: string, active: bool}>}>
 */
function seatingPlan(array $rows, ?Hall $hall = null): array
{
    $types = ['S' => ['standard', 2], 'P' => ['premium', 2], 'R' => ['recliner', 3], 'D' => ['sofa', 4], 'B' => ['standard', 2]];
    $ids = $hall?->seats()->orderBy('grid_y')->orderBy('grid_x')->pluck('id') ?? collect();

    return array_map(function (string $row) use ($types, $ids): array {
        $x = 1;
        $seats = [];

        foreach (str_split($row) as $symbol) {
            if (isset($types[$symbol])) {
                $seats[] = ['id' => $ids->shift(), 'x' => $x, 'type' => $types[$symbol][0], 'active' => $symbol !== 'B'];
            }

            $x += $types[$symbol][1] ?? ($symbol === '-' ? 1 : 2);
        }

        return ['section' => null, 'seats' => $seats];
    }, $rows);
}

function hallWithPlan(string ...$rows): Hall
{
    $hall = Hall::factory()->create();
    app(SaveHall::class)->handle($hall, $hall->only(['cinema_id', 'name', 'is_active']), seatingPlan($rows));

    return $hall;
}

function seatLabels(Hall $hall): array
{
    return $hall->seats()->orderBy('grid_y')->orderBy('grid_x')->get()->map->label()->all();
}

function sellFirstSeat(Hall $hall): void
{
    $booking = Booking::factory()->for(Showtime::factory()->for($hall));
    SeatReservation::factory()->for($booking)->for($hall->seats()->orderBy('id')->first())->confirmed()->create();
}

it('creates a hall with uneven rows, wide seats, sections and aisles', function () {
    $cinema = Cinema::factory()->create();
    $plan = seatingPlan(['-SS.B', 'PDR']);
    $plan[1]['section'] = 'Balcony';

    Livewire::actingAs(User::factory()->admin()->create())
        ->test('pages::admin.halls.form')
        ->set('name', 'Hall 1')
        ->call('save', $plan)
        ->assertHasNoErrors()
        ->assertRedirect(route('admin.halls.index'));

    $hall = Hall::sole();
    expect($hall)->name->toBe('Hall 1')->cinema_id->toBe($cinema->id)
        ->and(seatLabels($hall))->toBe(['A1', 'A2', 'A3', 'B1', 'B2', 'B3'])
        ->and($hall->seats()->orderBy('id')->pluck('grid_x')->all())->toBe([2, 4, 8, 1, 3, 7])
        ->and($hall->seats()->where('is_active', false)->sole()->label())->toBe('A3')
        ->and($hall->seats()->where('section', 'Balcony')->count())->toBe(3);
});

it('keeps every seat when rows move and an aisle is added', function () {
    $hall = hallWithPlan('SSSS', 'SSSS');
    $before = $hall->seats()->orderBy('id')->get()->map(fn (Seat $seat) => [$seat->id, $seat->label()])->all();

    Livewire::actingAs(User::factory()->admin()->create())
        ->test('pages::admin.halls.form', ['hall' => $hall])
        ->call('save', seatingPlan(['SS.SS', '-SSSP'], $hall))
        ->assertHasNoErrors();

    $seats = $hall->seats()->orderBy('id')->get();
    expect($seats->map(fn (Seat $seat) => [$seat->id, $seat->label()])->all())->toBe($before)
        ->and($seats->last())->grid_x->toBe(8)->type->toBe(SeatType::Premium);
});

it('renumbers the seats behind a removed one', function () {
    $hall = hallWithPlan('SSS', 'SS');
    $plan = seatingPlan(['SSS', 'SS'], $hall);
    array_shift($plan[0]['seats']);

    Livewire::actingAs(User::factory()->admin()->create())
        ->test('pages::admin.halls.form', ['hall' => $hall])
        ->call('save', $plan)
        ->assertHasNoErrors();

    expect(seatLabels($hall))->toBe(['A1', 'A2', 'B1', 'B2']);
});

it('blocks adding or removing seats while tickets are sold for an upcoming show', function (string $row) {
    $hall = hallWithPlan('SSS');
    sellFirstSeat($hall);

    Livewire::actingAs(User::factory()->admin()->create())
        ->test('pages::admin.halls.form', ['hall' => $hall])
        ->call('save', seatingPlan([$row], $hall))
        ->assertHasErrors('seats');

    expect(seatLabels($hall))->toBe(['A1', 'A2', 'A3']);
})->with(['removing' => 'SS', 'adding' => 'SSSS']);

it('blocks swapping two seats while tickets are sold', function () {
    $hall = hallWithPlan('SS');
    sellFirstSeat($hall);
    $plan = seatingPlan(['SS'], $hall);
    [$plan[0]['seats'][0]['id'], $plan[0]['seats'][1]['id']] = [$plan[0]['seats'][1]['id'], $plan[0]['seats'][0]['id']];

    Livewire::actingAs(User::factory()->admin()->create())
        ->test('pages::admin.halls.form', ['hall' => $hall])
        ->call('save', $plan)
        ->assertHasErrors('seats');
});

it('still allows broken seats and new types while tickets are sold', function () {
    $hall = hallWithPlan('SSS');
    sellFirstSeat($hall);

    Livewire::actingAs(User::factory()->admin()->create())
        ->test('pages::admin.halls.form', ['hall' => $hall])
        ->call('save', seatingPlan(['SPB'], $hall))
        ->assertHasNoErrors();

    expect($hall->seats()->where('is_active', false)->sole()->label())->toBe('A3')
        ->and($hall->seats()->where('type', SeatType::Premium)->sole()->label())->toBe('A2');
});

it('keeps seats that have past bookings', function () {
    $hall = hallWithPlan('SSS');
    $showtime = Showtime::factory()->for($hall)->startingAt(now()->subDays(3))->create();
    BookingItem::factory()->for(Booking::factory()->for($showtime))->for(Seat::firstWhere('number', 3))->create();

    Livewire::actingAs(User::factory()->admin()->create())
        ->test('pages::admin.halls.form', ['hall' => $hall])
        ->call('save', seatingPlan(['SS'], $hall))
        ->assertHasErrors('seats')
        ->assertSee('Seat A3 has past bookings');

    expect($hall->seats()->count())->toBe(3);
});

it('rejects seats that belong to another hall', function () {
    $hall = hallWithPlan('S');
    $other = hallWithPlan('S');

    Livewire::actingAs(User::factory()->admin()->create())
        ->test('pages::admin.halls.form', ['hall' => $hall])
        ->call('save', seatingPlan(['S'], $other))
        ->assertHasErrors('seats');

    expect($other->seats()->count())->toBe(1);
});

it('rejects an invalid seating plan', function (array $seats) {
    Cinema::factory()->create();

    Livewire::actingAs(User::factory()->admin()->create())
        ->test('pages::admin.halls.form')
        ->set('name', 'Hall 1')
        ->call('save', $seats === [] ? [] : [['section' => null, 'seats' => $seats]])
        ->assertHasErrors();

    expect(Hall::count())->toBe(0);
})->with([
    'no seats' => [[]],
    'outside the hall' => [[['id' => null, 'x' => 241, 'type' => 'standard', 'active' => true]]],
    'unknown type' => [[['id' => null, 'x' => 1, 'type' => 'throne', 'active' => true]]],
    'missing position' => [[['id' => null, 'type' => 'standard', 'active' => true]]],
    'seat on top of a sofa' => [[
        ['id' => null, 'x' => 1, 'type' => 'sofa', 'active' => true],
        ['id' => null, 'x' => 4, 'type' => 'standard', 'active' => true],
    ]],
]);

it('requires a hall name that is unique in the cinema', function () {
    $hall = Hall::factory()->create(['name' => 'Hall 1']);

    Livewire::actingAs(User::factory()->admin()->create())
        ->test('pages::admin.halls.form')
        ->set('cinema_id', $hall->cinema_id)
        ->set('name', 'Hall 1')
        ->call('save', seatingPlan(['S']))
        ->assertHasErrors(['name' => 'unique']);
});

it('does not close a hall that has shows coming up', function () {
    $hall = hallWithPlan('S');
    Showtime::factory()->for($hall)->create();

    Livewire::actingAs(User::factory()->admin()->create())
        ->test('pages::admin.halls.form', ['hall' => $hall])
        ->set('is_active', false)
        ->call('save', seatingPlan(['S']))
        ->assertHasErrors('is_active');

    expect($hall->refresh()->is_active)->toBeTrue();
});

it('deletes a hall only when it never had a show', function () {
    $unused = hallWithPlan('SS');
    $used = hallWithPlan('SS');
    Showtime::factory()->for($used)->cancelled()->create();
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test('pages::admin.halls.form', ['hall' => $unused])->call('delete')->assertRedirect(route('admin.halls.index'));
    Livewire::test('pages::admin.halls.form', ['hall' => $used])->call('delete')->assertHasErrors('delete');

    $this->assertModelMissing($unused);
    $this->assertModelExists($used);
});
