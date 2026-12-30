<?php

use App\Models\Hall;
use App\Models\User;
use Livewire\Livewire;

it('returns 403 to customers', function (string $path) {
    $this->actingAs(User::factory()->create())->get($path)->assertForbidden();
})->with(['list' => '/admin/halls', 'add form' => '/admin/halls/create']);

it('counts working seats by type and marks closed halls', function () {
    $hall = Hall::factory()->withSeats(4, 6)->create(['name' => 'Hall 1', 'is_active' => false]);
    $hall->seats()->where('row_label', 'A')->where('number', 1)->update(['is_active' => false]);

    Livewire::actingAs(User::factory()->admin()->create())
        ->test('pages::admin.halls.index')
        ->assertSee(['Hall 1', '23 seats', 'Standard 5, Premium 12, Recliner 6, Broken 1', 'Closed']);
});
