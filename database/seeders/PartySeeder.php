<?php

/*
Copyright (c) 2026 Vishnupriyan R.
All Rights Reserved.
Developer: Vishnupriyan R
Website: https://vishnupriyanweb.free.nf/
Email: vishnupriyanrenganathan@gmail.com
Mobile: +91 9629760070
Unauthorized copying, redistribution, modification,
or commercial exploitation without written permission
is prohibited, except where permitted by applicable law.
*/

namespace Database\Seeders;

use App\Models\Company;
use App\Models\Customer;
use App\Models\Supplier;
use Illuminate\Database\Seeder;

/**
 * Demo suppliers + customers (PLAN Phase 2 task 2.5).
 *
 * Three of each per active company, one deliberately inactive so the
 * deactivate-vs-delete UI state is always visible. Every row is upserted on
 * (company_id, code), so `php artisan db:seed` stays idempotent (TESTPLAN §6).
 */
class PartySeeder extends Seeder
{
    public function run(): void
    {
        Company::query()
            ->where('is_active', true)
            ->orderBy('id')
            ->get()
            ->each(function (Company $company): void {
                foreach ($this->suppliers() as $supplier) {
                    Supplier::updateOrCreate(
                        ['company_id' => $company->id, 'code' => $supplier['code']],
                        $supplier,
                    );
                }

                foreach ($this->customers() as $customer) {
                    Customer::updateOrCreate(
                        ['company_id' => $company->id, 'code' => $customer['code']],
                        $customer,
                    );
                }
            });
    }

    /**
     * Demo textile vendors — fibre, dyes/chemicals and machinery spares.
     *
     * @return array<int, array<string, mixed>>
     */
    private function suppliers(): array
    {
        return [
            [
                'code' => 'SUP-001',
                'name' => 'Sri Dhanalakshmi Yarns',
                'contact_person' => 'Ravi Kumar',
                'phone' => '+91 98765 43210',
                'email' => 'sales@dhanalakshmiyarns.test',
                'address' => '12, Textile Mill Road',
                'city' => 'Tiruppur',
                'state' => 'Tamil Nadu',
                'pincode' => '641604',
                'country' => 'India',
                'tax_number' => '33AABCD1234E1Z5',
                'payment_terms' => '30 days after receipt',
                'is_active' => true,
            ],
            [
                'code' => 'SUP-002',
                'name' => 'Kovai Dyes & Chemicals',
                'contact_person' => 'Meena Sundaram',
                'phone' => '+91 98430 11223',
                'email' => 'orders@kovaidyes.test',
                'address' => 'Plot 8, SIDCO Industrial Estate',
                'city' => 'Coimbatore',
                'state' => 'Tamil Nadu',
                'pincode' => '641021',
                'country' => 'India',
                'tax_number' => '33KOVAI5678F1Z2',
                'payment_terms' => '15 days after receipt',
                'is_active' => true,
            ],
            [
                'code' => 'SUP-003',
                'name' => 'Texmac Spares',
                'contact_person' => 'Jignesh Patel',
                'phone' => '+91 99090 44556',
                'email' => 'spares@texmac.test',
                'address' => 'Ring Road, Sachin GIDC',
                'city' => 'Surat',
                'state' => 'Gujarat',
                'pincode' => '394230',
                'country' => 'India',
                'tax_number' => '24TEXMA9012G1Z8',
                'payment_terms' => 'Advance before dispatch',
                'is_active' => false, // deactivated vendor — delete must stay blocked by policy
            ],
        ];
    }

    /**
     * Demo buyers — knits, export fabrics and weaving mills.
     *
     * @return array<int, array<string, mixed>>
     */
    private function customers(): array
    {
        return [
            [
                'code' => 'CUS-001',
                'name' => 'Anand Knits',
                'contact_person' => 'Anand Krishnan',
                'phone' => '+91 90250 66778',
                'email' => 'purchase@anandknits.test',
                'address' => '44, Knitwear Street',
                'city' => 'Tiruppur',
                'state' => 'Tamil Nadu',
                'pincode' => '641602',
                'country' => 'India',
                'tax_number' => '33ANAND3456H1Z1',
                'is_active' => true,
            ],
            [
                'code' => 'CUS-002',
                'name' => 'Bharathi Fabrics Export',
                'contact_person' => 'Lakshmi Narayanan',
                'phone' => '+91 94420 88990',
                'email' => 'export@bharathifabrics.test',
                'address' => 'Unit 3, Export Processing Zone',
                'city' => 'Chennai',
                'state' => 'Tamil Nadu',
                'pincode' => '600045',
                'country' => 'India',
                'tax_number' => '33BHARA7890J1Z4',
                'is_active' => true,
            ],
            [
                'code' => 'CUS-003',
                'name' => 'Sree Weaving Mills',
                'contact_person' => 'Ganesh Iyer',
                'phone' => '+91 90800 12345',
                'email' => 'stores@sreeweaving.test',
                'address' => '18, Powerloom Colony',
                'city' => 'Erode',
                'state' => 'Tamil Nadu',
                'pincode' => '638001',
                'country' => 'India',
                'tax_number' => '33SREEW2345K1Z7',
                'is_active' => false, // dormant account — kept for historical orders
            ],
        ];
    }
}
