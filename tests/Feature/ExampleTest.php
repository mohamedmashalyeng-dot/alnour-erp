<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_login(): void
    {
        $this->get('/dashboard')->assertRedirect(route('login'));
    }

    public function test_site_root_is_the_public_website_and_erp_is_under_dashboard(): void
    {
        $this->get('/')->assertOk();
        $this->assertSame(url('/dashboard'), route('dashboard'));
        $this->assertSame(url('/dashboard/login'), route('login'));
        $this->assertSame(url('/dashboard/products'), route('products.index'));
    }

    public function test_login_page_renders_in_arabic_rtl(): void
    {
        $this->get(route('login'))->assertOk()->assertSee('dir="rtl"', false);
    }
}
