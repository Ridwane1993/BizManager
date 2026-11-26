<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Client;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class InvoiceCorrectionTest extends TestCase
{
    use RefreshDatabase;

    public function test_invoice_fields_are_corrected_and_totals_recalculated(): void
    {
        [$admin, $sale] = $this->createSale();
        $this->actingAs($admin);

        $this->post(route('sales.invoices.store', $sale), [
            'tax_rate' => '0',
            'due_date' => now()->addDays(30)->toDateString(),
        ])->assertRedirect();

        $invoice = Invoice::firstOrFail();
        $dueDate = now()->addDays(10)->toDateString();

        $this->get(route('invoices.edit', $invoice))
            ->assertOk()
            ->assertSee($invoice->invoice_number);

        $this->put(route('invoices.update', $invoice), [
            'tax_rate' => '10',
            'due_date' => $dueDate,
            'notes' => 'Correction QA',
        ])->assertRedirect(route('invoices.show', $invoice));

        $invoice->refresh();

        $this->assertSame(10.0, (float) $invoice->tax_rate);
        $this->assertSame(10.0, (float) $invoice->tax_amount);
        $this->assertSame(110.0, (float) $invoice->total_amount);
        $this->assertSame($dueDate, $invoice->due_date->toDateString());
        $this->assertSame('Correction QA', $invoice->notes);

        $this->get(route('invoices.show', $invoice))
            ->assertOk()
            ->assertSee('Correction QA')
            ->assertSee('110,00');
    }

    public function test_sent_paid_or_already_paid_invoice_cannot_be_corrected(): void
    {
        [$admin, $sale] = $this->createSale();
        $this->actingAs($admin);

        $this->post(route('sales.invoices.store', $sale), [
            'tax_rate' => '0',
        ])->assertRedirect();

        $invoice = Invoice::firstOrFail();
        $invoice->update(['sent_at' => now()]);

        $this->get(route('invoices.edit', $invoice))->assertForbidden();
        $this->put(route('invoices.update', $invoice), [
            'tax_rate' => '10',
            'due_date' => now()->addDays(10)->toDateString(),
        ])->assertForbidden();

        $invoice->update([
            'sent_at' => null,
            'payment_status' => 'paid',
        ]);

        $this->get(route('invoices.edit', $invoice))->assertForbidden();

        $invoice->update(['payment_status' => 'unpaid']);

        $this->post(route('invoices.payments.store', $invoice), [
            'amount' => '10',
            'paid_at' => now()->toDateString(),
        ])->assertRedirect();

        $this->get(route('invoices.edit', $invoice))->assertForbidden();

        $employee = User::factory()->create([
            'company_id' => $admin->company_id,
            'role' => 'employee',
        ]);

        $this->actingAs($employee)
            ->get(route('invoices.edit', $invoice))
            ->assertForbidden();
    }

    public function test_mistaken_payment_can_be_deleted_and_status_recalculated(): void
    {
        [$admin, $sale] = $this->createSale();
        $this->actingAs($admin);

        $this->post(route('sales.invoices.store', $sale), [
            'tax_rate' => '0',
        ])->assertRedirect();

        $invoice = Invoice::firstOrFail();

        $this->post(route('invoices.payments.store', $invoice), [
            'amount' => '40',
            'paid_at' => now()->toDateString(),
            'note' => 'Paiement erroné',
        ])->assertRedirect();

        $payment = InvoicePayment::firstOrFail();

        $this->assertSame('partial', $invoice->fresh()->payment_status);

        $this->get(route('invoices.show', $invoice))
            ->assertOk()
            ->assertSee('Paiement erroné')
            ->assertSee(route('invoices.payments.destroy', [$invoice, $payment]));

        $this->delete(route('invoices.payments.destroy', [$invoice, $payment]))
            ->assertRedirect(route('invoices.show', $invoice));

        $this->assertDatabaseMissing('invoice_payments', [
            'id' => $payment->getKey(),
        ]);
        $this->assertSame('unpaid', $invoice->fresh()->payment_status);
        $this->assertSame(0.0, $invoice->paidAmount());
        $this->assertSame(100.0, $invoice->remainingAmount());
    }

    public function test_unpaid_unsent_invoice_can_be_deleted_and_recreated(): void
    {
        [$admin, $sale] = $this->createSale();
        $this->actingAs($admin);

        $this->post(route('sales.invoices.store', $sale), [
            'tax_rate' => '0',
        ])->assertRedirect();

        $invoice = Invoice::firstOrFail();

        $this->delete(route('invoices.destroy', $invoice))
            ->assertRedirect(route('sales.show', $sale));

        $this->assertDatabaseMissing('invoices', [
            'id' => $invoice->getKey(),
        ]);
        $this->assertFalse($sale->invoice()->exists());

        $this->post(route('sales.invoices.store', $sale), [
            'tax_rate' => '0',
        ])->assertRedirect();

        $this->assertSame(1, Invoice::count());

        $newInvoice = Invoice::firstOrFail();
        $newInvoice->update(['sent_at' => now()]);

        $this->delete(route('invoices.destroy', $newInvoice))
            ->assertForbidden();
    }

    /**
     * @return array{0: User, 1: Sale}
     */
    private function createSale(): array
    {
        $company = Company::create([
            'name' => 'Invoice correction company',
            'slug' => 'invoice-correction-'.Str::uuid(),
        ]);

        $admin = User::factory()->create([
            'company_id' => $company->getKey(),
            'role' => 'admin',
        ]);

        $this->actingAs($admin);

        $client = Client::create([
            'name' => 'Correction customer',
            'email' => 'correction@example.com',
        ]);

        $category = Category::create([
            'name' => 'Correction category '.Str::uuid(),
        ]);

        $product = Product::create([
            'category_id' => $category->getKey(),
            'name' => 'Correction product',
            'reference' => 'COR-'.Str::upper(Str::random(6)),
            'purchase_price' => 25,
            'selling_price' => 50,
            'stock' => 4,
            'stock_alert_threshold' => 1,
        ]);

        $sale = Sale::create([
            'client_id' => $client->getKey(),
            'sale_number' => 'V-'.Str::upper(Str::random(10)),
            'sale_date' => now()->toDateString(),
            'total_amount' => 100,
            'status' => 'completed',
        ]);

        $sale->items()->create([
            'product_id' => $product->getKey(),
            'quantity' => 2,
            'unit_price' => 50,
            'subtotal' => 100,
        ]);

        return [$admin, $sale];
    }
}
