@can('procurement.suppliers.manage')
<section class="card">
    <div class="section-heading"><div><h2>Register supplier</h2><p class="muted">Capture contact details and due-diligence evidence before issuing purchase orders.</p></div></div>
    <form method="post" action="{{ route('procurement.suppliers.store') }}" class="stack-form">
        @csrf
        <div class="form-grid">
            <label>Supplier name<input name="name" required maxlength="180"></label>
            <label>Email<input name="email" type="email" maxlength="180"></label>
            <label>Phone<input name="phone" maxlength="50"></label>
            <label>Tax number<input name="tax_number" maxlength="80"></label>
        </div>
        <label>Address<textarea name="address" rows="2" maxlength="3000"></textarea></label>
        <label>Due diligence notes<textarea name="due_diligence_notes" rows="2" maxlength="5000" placeholder="Verification, risk checks, documents reviewed"></textarea></label>
        <button class="button button-primary">Register supplier</button>
    </form>
</section>
@else
<section class="card"><p class="muted">You can review the supplier register, but registering suppliers needs the supplier management permission.</p></section>
@endcan
