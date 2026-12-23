<?php

namespace Tests\\Feature;

use Tests\\TestCase;

class AdminAccessTest extends TestCase
{
    /** @test */
    public function guests_cannot_access_admin_pages_or_mutations()
    {
        $this->get('/admin')->assertRedirect('/login');
        $this->get('/admin/reports')->assertRedirect('/login');
        $this->get('/admin/statistics')->assertRedirect('/login');
        $this->get('/admin/settings')->assertRedirect('/login');
        $this->delete('/admin/1')->assertRedirect('/login');
        $this->post('/admin/reports/export')->assertRedirect('/login');
    }

    /** @test */
    public function guests_cannot_access_guest_data_lookup()
    {
        $this->get('/get-guest-by-phone?nope=08123456789')
            ->assertRedirect('/login');
    }

    /** @test */
    public function guests_cannot_access_private_guest_photos()
    {
        $this->get('/guest-photos/nonexistent.jpg')
            ->assertRedirect('/login');
    }
}
