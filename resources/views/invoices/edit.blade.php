@extends('layouts.app')

@section('title', 'Corriger la facture '.$invoice->invoice_number)

@section('content')
<div class="container-fluid py-4">
    <div class="mb-4">
        <a href="{{ route('invoices.show', $invoice) }}" class="btn btn-link px-0 text-decoration-none">
            <i class="bi bi-arrow-left me-1"></i>
            Retour à la facture
        </a>
        <h1 class="h3 mb-1">Corriger la facture</h1>
        <p class="text-muted mb-0">
            {{ $invoice->invoice_number }} — {{ $invoice->client_name }}
        </p>
    </div>

    <x-validation-errors message="La correction n’a pas pu être enregistrée :" />

    <div class="row g-4">
        <div class="col-12 col-xl-7">
            <section class="card border-0 shadow-sm" aria-labelledby="invoice-edit-heading">
                <div class="card-body">
                    <h2 id="invoice-edit-heading" class="h5 mb-3">Champs corrigeables</h2>

                    <p class="small text-muted">
                        Le client, les produits et les prix unitaires sont figés dans la facture.
                        Si une erreur porte sur ces éléments, supprimez la facture puis recréez-la depuis la vente.
                    </p>

                    <form method="POST" action="{{ route('invoices.update', $invoice) }}">
                        @csrf
                        @method('PUT')

                        <div class="mb-3">
                            <label for="tax_rate" class="form-label">Taux de taxe (%)</label>
                            <input
                                type="number"
                                id="tax_rate"
                                name="tax_rate"
                                class="form-control @error('tax_rate') is-invalid @enderror"
                                value="{{ old('tax_rate', $invoice->tax_rate) }}"
                                min="0"
                                max="100"
                                step="0.01"
                                inputmode="decimal"
                                required
                            >
                            @error('tax_rate')
                                <div class="invalid-feedback d-block">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="mb-3">
                            <label for="due_date" class="form-label">Date d’échéance</label>
                            <input
                                type="date"
                                id="due_date"
                                name="due_date"
                                class="form-control @error('due_date') is-invalid @enderror"
                                value="{{ old('due_date', $invoice->due_date->toDateString()) }}"
                                min="{{ now()->toDateString() }}"
                            >
                            @error('due_date')
                                <div class="invalid-feedback d-block">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="mb-4">
                            <label for="notes" class="form-label">Notes</label>
                            <textarea
                                id="notes"
                                name="notes"
                                rows="4"
                                maxlength="1000"
                                class="form-control @error('notes') is-invalid @enderror"
                            >{{ old('notes', $invoice->notes) }}</textarea>
                            @error('notes')
                                <div class="invalid-feedback d-block">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="d-flex flex-wrap gap-2">
                            <button type="submit" class="btn btn-primary">
                                <i class="bi bi-check2 me-1"></i>
                                Enregistrer la correction
                            </button>
                            <a href="{{ route('invoices.show', $invoice) }}" class="btn btn-outline-secondary">
                                Annuler
                            </a>
                        </div>
                    </form>
                </div>
            </section>
        </div>

        <div class="col-12 col-xl-5">
            <section class="card border-0 shadow-sm" aria-labelledby="invoice-summary-heading">
                <div class="card-body">
                    <h2 id="invoice-summary-heading" class="h5 mb-3">Récapitulatif</h2>

                    <div
                        data-invoice-summary
                        data-subtotal="{{ number_format((float) $invoice->subtotal, 2, '.', '') }}"
                    >
                        <div class="d-flex justify-content-between mb-2">
                            <span>Sous-total</span>
                            <span>{{ number_format((float) $invoice->subtotal, 2, ',', ' ') }} FCFA</span>
                        </div>
                        <div class="d-flex justify-content-between mb-2">
                            <span>Taxe estimée</span>
                            <span id="invoiceTaxAmount" data-invoice-tax-amount>0,00 FCFA</span>
                        </div>
                        <div class="d-flex justify-content-between border-top pt-3 mt-3 fw-bold fs-5">
                            <span>Total estimé</span>
                            <span id="invoiceTotal">—</span>
                        </div>
                    </div>

                    <p class="small text-muted mt-4 mb-0">
                        Les montants sont recalculés côté serveur lors de l’enregistrement.
                    </p>
                </div>
            </section>
        </div>
    </div>
</div>
@endsection
