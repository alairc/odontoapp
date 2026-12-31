<?php

declare(strict_types=1);

use Tests\Support\Authorization\ExampleGuardedRoutes;
use Tests\Support\Authorization\Fixtures\EmptyCallFixture;
use Tests\Support\Authorization\PermissionRouteFixtures;
use Tests\Support\Authorization\PermissionRouteProbe;

/*
 * S-08 generated from the route list (ADR-0015, Conformidade): every API route
 * whose use case requires a permission answers 403 FORBIDDEN, naming the key, to
 * a user without it. The self-tests prove the probe on example routes.
 */

test('RN-IAM-020: every API route that requires a permission answers 403 naming the key to a user without it (S-08)', function (): void {
    $result = PermissionRouteProbe::run($this, PermissionRouteFixtures::all());

    expect($result['failures'])->toBe([])
        ->and($result['checked'])->toEqualCanonicalizing(array_keys(PermissionRouteFixtures::all()));
});

test('S-08: the probe finds the routes and the key each one requires', function (): void {
    $found = array_map(
        static fn (array $guarded): string => array_values(array_diff($guarded[0]->methods(), ['HEAD']))[0].' '.$guarded[0]->uri().' '.$guarded[1],
        PermissionRouteProbe::guardedRoutes(),
    );

    expect($found)->toEqualCanonicalizing([
        'POST api/v1/users/invitations users.create',
        'GET api/v1/users/{user}/permissions users.view',
        'GET api/v1/users users.view',
        'DELETE api/v1/users/{user} users.delete',
        'DELETE api/v1/users/invitations/{invitation} users.create',
        'POST api/v1/users/invitations/{invitation}/resend users.create',
        'PUT api/v1/users/{user}/profile users.edit',
        'POST api/v1/patients patients.manage',
        'PUT api/v1/patients/{patient} patients.manage',
        'DELETE api/v1/patients/{patient} patients.delete',
        'PUT api/v1/agendas/{professional}/working-hours schedule.configure',
        'POST api/v1/agendas/{professional}/appointments schedule.manage',
        'POST api/v1/agendas/{professional}/appointment-series/preview schedule.manage',
        'POST api/v1/agendas/{professional}/appointment-series schedule.manage',
        'POST api/v1/agendas/{professional}/blocks schedule.configure',
        'DELETE api/v1/agenda-blocks/{block} schedule.configure',
        'POST api/v1/clinic-holidays schedule.configure',
        'DELETE api/v1/clinic-holidays/{holiday} schedule.configure',
        'PUT api/v1/appointments/{appointment}/time schedule.manage',
        'PUT api/v1/appointments/{appointment}/status schedule.manage',
        'PUT api/v1/appointments/{appointment}/reminder schedule.manage',
        'PUT api/v1/appointments/{appointment}/note schedule.manage',
        'POST api/v1/waitlist schedule.manage',
        'PUT api/v1/waitlist/{waitlistRequest} schedule.manage',
        'POST api/v1/waitlist/{waitlistRequest}/close schedule.manage',
        'GET api/v1/patients/{patient}/clinical-notes clinical.view',
        'POST api/v1/patients/{patient}/clinical-notes clinical.write',
        'GET api/v1/patients/{patient}/clinical-notes/appointments clinical.write',
        'PUT api/v1/clinical-notes/{note} clinical.write',
        'POST api/v1/clinical-notes/{note}/annul clinical.write',
        'POST api/v1/clinical-notes/{note}/addenda clinical.write',
        'POST api/v1/note-templates catalog.manage',
        'PUT api/v1/note-templates/{category} catalog.manage',
        'DELETE api/v1/note-templates/{category} catalog.manage',
        'POST api/v1/prescription-templates catalog.manage',
        'PUT api/v1/prescription-templates/{template} catalog.manage',
        'DELETE api/v1/prescription-templates/{template} catalog.manage',
        'POST api/v1/exam-groups catalog.manage',
        'PUT api/v1/exam-groups/{group} catalog.manage',
        'DELETE api/v1/exam-groups/{group} catalog.manage',
        'POST api/v1/exam-groups/{group}/exams catalog.manage',
        'PUT api/v1/exam-groups/{group}/exams/{exam} catalog.manage',
        'POST api/v1/procedure-groups catalog.manage',
        'PUT api/v1/procedure-groups/{group} catalog.manage',
        'DELETE api/v1/procedure-groups/{group} catalog.manage',
        'POST api/v1/procedures catalog.manage',
        'PUT api/v1/procedures/{procedure} catalog.manage',
        'DELETE api/v1/procedures/{procedure} catalog.manage',
        'POST api/v1/price-tables catalog.manage',
        'PUT api/v1/price-tables/{table} catalog.manage',
        'DELETE api/v1/price-tables/{table} catalog.manage',
        'PUT api/v1/price-tables/{table}/prices/{procedure} catalog.manage',
        'POST api/v1/price-tables/{table}/adjustments/preview catalog.manage',
        'POST api/v1/price-tables/{table}/adjustments catalog.manage',
        'GET api/v1/patients/{patient}/exam-requests clinical.view',
        'POST api/v1/patients/{patient}/exam-requests clinical.write',
        'GET api/v1/exam-requests/{request} clinical.view',
        'DELETE api/v1/exam-requests/{request} clinical.write',
        'POST api/v1/exam-requests/{request}/annul clinical.write',
        'GET api/v1/exam-requests/{request}/pdf clinical.view',
        'POST api/v1/exam-requests/{request}/files clinical.write',
        'GET api/v1/patients/{patient}/certificates clinical.view',
        'POST api/v1/patients/{patient}/certificates clinical.documents',
        'GET api/v1/certificates/{certificate} clinical.view',
        'PUT api/v1/certificates/{certificate} clinical.documents',
        'DELETE api/v1/certificates/{certificate} clinical.documents',
        'POST api/v1/certificates/{certificate}/issue clinical.documents',
        'POST api/v1/certificates/{certificate}/annul clinical.documents',
        'GET api/v1/certificates/{certificate}/pdf clinical.view',
        'GET api/v1/patients/{patient}/prescriptions clinical.view',
        'POST api/v1/patients/{patient}/prescriptions clinical.documents',
        'GET api/v1/prescriptions/{prescription} clinical.view',
        'PUT api/v1/prescriptions/{prescription} clinical.documents',
        'DELETE api/v1/prescriptions/{prescription} clinical.documents',
        'POST api/v1/prescriptions/{prescription}/issue clinical.documents',
        'POST api/v1/prescriptions/{prescription}/annul clinical.documents',
        'GET api/v1/prescriptions/{prescription}/pdf clinical.view',
        'GET api/v1/patients/{patient}/treatment-plans plans.view',
        'POST api/v1/patients/{patient}/treatment-plans plans.create',
        'GET api/v1/treatment-plans/{plan} plans.view',
        'PUT api/v1/treatment-plans/{plan} plans.edit_any',
        'DELETE api/v1/treatment-plans/{plan} plans.delete_any',
        'POST api/v1/treatment-plans/{plan}/refusal plans.edit_any',
        'GET api/v1/treatment-plans/{plan}/installment-proposal plans.view',
        'POST api/v1/treatment-plans/{plan}/approval plans.edit_any',
        'POST api/v1/treatment-plans/{plan}/items/{item}/executions plans.edit_any',
        'DELETE api/v1/treatment-plans/{plan}/executions/{execution} plans.edit_any',
        'POST api/v1/treatment-plans/{plan}/closure plans.edit_any',
        'POST api/v1/treatment-plans/{plan}/cancellation plans.delete_any',
        'POST api/v1/treatment-plans/{plan}/amendment-preview plans.edit_any',
        'POST api/v1/treatment-plans/{plan}/amendments plans.edit_any',
        'GET api/v1/treatment-plans/{plan}/installments plans.view',
        'PATCH api/v1/treatment-plans/{plan}/installments/{installment} payments.manage',
        'PUT api/v1/treatment-plans/{plan}/installments/{installment}/invoice payments.manage',
        'POST api/v1/treatment-plans/{plan}/installments/{installment}/payments payments.manage',
        'POST api/v1/treatment-plans/{plan}/payments/{payment}/reversal payments.manage',
        'GET api/v1/patients/{patient}/receivables plans.view',
        'GET api/v1/plan-accounts plans.view',
        'GET api/v1/reports/overdue reports.financial',
        'GET api/v1/reports/payments reports.financial',
        'GET api/v1/subscription/invoices reports.financial',
        'GET api/v1/subscription/invoices/{invoice}/fiscal-note/{kind}/link reports.financial',
        'GET api/v1/subscription/invoices/{invoice}/fiscal-note/{kind}/content reports.financial',
        'GET api/v1/exam-files/{file}/link clinical.view',
        'GET api/v1/exam-files/{file}/content clinical.view',
        'DELETE api/v1/exam-files/{file} clinical.write',
        'GET api/v1/exam-storage clinical.view',
        'GET api/v1/patients/{patient}/anamnesis clinical.view',
        'POST api/v1/patients/{patient}/anamnesis clinical.write',
        'GET api/v1/anamnesis/{anamnesis} clinical.view',
        'POST api/v1/anamnesis/{anamnesis}/review clinical.write',
        'POST api/v1/patients/{patient}/anamnesis-links clinical.write',
        'POST api/v1/anamnesis-links/{link}/revoke clinical.write',
        'GET api/v1/treatment-plans/{plan}/pdf plans.view',
        'GET api/v1/treatment-plans/{plan}/payments/{payment}/receipt plans.view',
        'GET api/v1/reports/birthdays reports.view',
        'GET api/v1/reports/patients-to-return reports.view',
        'GET api/v1/reports/attended-patients reports.view',
        'GET api/v1/reports/overdue/export reports.financial',
        'GET api/v1/reports/payments/export reports.financial',
        'GET api/v1/reports/birthdays/export reports.view',
        'GET api/v1/reports/patients-to-return/export reports.view',
        'GET api/v1/reports/attended-patients/export reports.view',
    ]);
});

test('S-08: a route that requires a permission without a fixture fails the probe (self-test)', function (): void {
    ExampleGuardedRoutes::register();

    $result = PermissionRouteProbe::run($this, ['GET api/v1/_test/guarded/checked' => EmptyCallFixture::class, 'GET api/v1/_test/gone' => EmptyCallFixture::class], ExampleGuardedRoutes::PREFIX);

    expect($result['failures'])->toBe([
        'GET api/v1/_test/guarded/unchecked: rota que exige users.view sem fixture em PermissionRouteFixtures (S-08)',
        'GET api/v1/_test/gone: fixture sem rota que exija permissão (rota renomeada ou caso de uso sem #[RequiresPermission]?)',
    ])->and($result['checked'])->toBe(['GET api/v1/_test/guarded/checked']);
});

test('S-08: a use case that declares a permission and never checks it fails the probe (self-test)', function (): void {
    ExampleGuardedRoutes::register();

    $result = PermissionRouteProbe::run($this, [
        'GET api/v1/_test/guarded/checked' => EmptyCallFixture::class,
        'GET api/v1/_test/guarded/unchecked' => EmptyCallFixture::class,
    ], ExampleGuardedRoutes::PREFIX);

    expect($result['failures'])->toBe([
        'GET api/v1/_test/guarded/unchecked: sem users.view recebeu 200 (esperado 403 FORBIDDEN com missing_permission)',
    ]);
});
