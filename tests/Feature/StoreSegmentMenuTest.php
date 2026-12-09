<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Support\Help;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StoreSegmentMenuTest extends TestCase
{
    use RefreshDatabase;

    public function test_fashion_store_shows_consignments_and_warranties(): void
    {
        config(['loja.segment' => 'infantil']);
        $admin = $this->admin();

        $this->actingAs($admin)->get('/')->assertOk()
            ->assertSee(route('consignments.index'), false)
            ->assertSee(route('warranty.index'), false);
        $this->assertNotNull(Help::find('condicionais', $admin));
        $this->assertNotNull(Help::find('garantias', $admin));
    }

    public function test_grocery_hides_consignments_and_warranties(): void
    {
        config(['loja.segment' => 'mercearia']);
        $admin = $this->admin();

        $this->actingAs($admin)->get('/')->assertOk()
            ->assertDontSee(route('consignments.index'), false)
            ->assertDontSee(route('warranty.index'), false);
        $this->assertNull(Help::find('condicionais', $admin));
        $this->assertNull(Help::find('garantias', $admin));
        $this->assertNull(Help::forRoute('consignments.index', $admin));

        $customer = Customer::create(['name' => 'Cliente Teste']);
        $this->get(route('customers.show', $customer))->assertOk()->assertDontSee('Nova condicional');
    }
}
