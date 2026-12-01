<?php

namespace Tests\Feature\Security;

use Tests\TestCase;

class PublicRegistrationDisabledTest extends TestCase
{
    public function test_public_school_admin_registration_is_not_exposed(): void
    {
        $this->get('/register')->assertNotFound();
        $this->post('/register', [
            'school_name' => 'Unapproved School',
            'name' => 'Unapproved Admin',
            'email' => 'unapproved-admin@example.test',
            'mobile_no' => '9876543210',
            'password' => 'NotAllowed123',
            'password_confirmation' => 'NotAllowed123',
        ])->assertNotFound();
    }
}
