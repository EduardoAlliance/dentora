import { Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import AuthenticatedLayout from '../../Layouts/AuthenticatedLayout';

const statusStyles = {
    active: 'bg-emerald-50 text-emerald-700 border-emerald-200',
    suspended: 'bg-amber-50 text-amber-700 border-amber-200',
    deleted: 'bg-red-50 text-red-700 border-red-200',
};

const billingStatusStyles = {
    trial: 'bg-blue-50 text-blue-700 border-blue-200',
    active: 'bg-emerald-50 text-emerald-700 border-emerald-200',
    pending: 'bg-amber-50 text-amber-700 border-amber-200',
    overdue: 'bg-red-50 text-red-700 border-red-200',
    inactive: 'bg-slate-50 text-slate-700 border-slate-200',
    not_found: 'bg-red-50 text-red-700 border-red-200',
};

const paymentStatusStyles = {
    pendiente: 'bg-amber-50 text-amber-700 border-amber-200',
    pagado: 'bg-emerald-50 text-emerald-700 border-emerald-200',
    vencido: 'bg-red-50 text-red-700 border-red-200',
    fallido: 'bg-red-50 text-red-700 border-red-200',
    cancelado: 'bg-slate-50 text-slate-700 border-slate-200',
};

function formatPrice(value) {
    return new Intl.NumberFormat('es-MX', {
        style: 'currency',
        currency: 'MXN',
    }).format(Number(value ?? 0));
}

function formatDate(value) {
    if (!value) return '—';
    return new Intl.DateTimeFormat('es-MX', { dateStyle: 'medium' }).format(new Date(value));
}

export default function TenantShow({ tenant, package: currentPackage, pending_payments, payment_history, totals, packages }) {
    const { errors } = usePage().props;
    const [confirmPayment, setConfirmPayment] = useState(null);

    function handleMarkPaid(payment) {
        setConfirmPayment(payment);
    }

    function confirmMarkPaid() {
        if (!confirmPayment) return;
        router.post(`/tenants/${tenant.id}/payments/${confirmPayment.id}/mark-paid`, {
            onSuccess: () => setConfirmPayment(null),
        });
    }

    function handleGeneratePayment() {
        if (confirm('¿Generar pago manual para este período?')) {
            router.post(`/tenants/${tenant.id}/generate-payment`, {
                onSuccess: () => {},
            });
        }
    }

    function confirmChangePackage(newPackageId) {
        if (confirm(`¿Cambiar plan a "${packages.find(p => p.id === newPackageId)?.name ?? 'desconocido'}"? El cambio afectará el próximo ciclo de facturación.`)) {
            router.put(`/tenants/${tenant.id}`, { package_id: newPackageId }, {
                onSuccess: () => {},
            });
        }
    }

    return (
        <AuthenticatedLayout>
            <div className="flex items-center justify-between">
                <div>
                    <Link href="/tenants" className="text-sm text-slate-500 hover:underline mb-2 inline-block">
                        ← Volver a Tenants
                    </Link>
                    <h1 className="text-2xl font-semibold text-slate-900">{tenant.name}</h1>
                    <p className="mt-1 text-sm text-slate-500">ID: {tenant.id} · RFC: {tenant.rfc ?? '—'}</p>
                </div>
            </div>

            {/* Status badges */}
            <div className="mt-4 flex flex-wrap items-center gap-3">
                <span className={`rounded-full border px-3 py-1 text-sm capitalize ${statusStyles[tenant.status] ?? statusStyles.suspended}`}>
                    {tenant.status}
                </span>
                <span className={`rounded-full border px-3 py-1 text-sm capitalize ${billingStatusStyles[tenant.billing_status] ?? billingStatusStyles.inactive}`}>
                    SaaS: {tenant.billing_status ?? '—'}
                </span>
                {tenant.trial_days_remaining !== undefined && tenant.trial_days_remaining > 0 && (
                    <span className="rounded-full border border-blue-200 bg-blue-50 px-3 py-1 text-sm text-blue-700">
                        Trial: {tenant.trial_days_remaining} días restantes
                    </span>
                )}
                {tenant.next_billing_date && (
                    <span className="rounded-full border border-slate-200 bg-slate-50 px-3 py-1 text-sm text-slate-600">
                        Próximo cobro: {formatDate(tenant.next_billing_date)}
                    </span>
                )}
            </div>

            <div className="mt-6 grid gap-6 md:grid-cols-2 lg:grid-cols-4">
                {/* Plan Card */}
                <div className="rounded-xl border border-slate-200 bg-white p-5">
                    <h3 className="text-sm font-medium text-slate-500">Plan Actual</h3>
                    <div className="mt-2">
                        {currentPackage ? (
                            <>
                                <p className="text-2xl font-bold text-slate-900">{currentPackage.name}</p>
                                <p className="text-sm text-slate-500">{formatPrice(currentPackage.price)} / mes</p>
                                <div className="mt-2 flex gap-1.5">
                                    <span className="rounded-full bg-slate-100 px-2 py-0.5 text-xs text-slate-600">
                                        {currentPackage.max_clinics} clínica(s)
                                    </span>
                                    <span className="rounded-full bg-slate-100 px-2 py-0.5 text-xs text-slate-600">
                                        {currentPackage.max_users} usuarios
                                    </span>
                                </div>
                            </>
                        ) : (
                            <p className="text-slate-400">Sin plan asignado</p>
                        )}
                    </div>
                    <div className="mt-4 pt-4 border-t border-slate-100">
                        <select
                            className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                            onChange={(e) => confirmChangePackage(e.target.value)}
                            value={tenant.package_id ?? ''}
                        >
                            <option value="">Cambiar plan...</option>
                            {packages.map((pkg) => (
                                <option key={pkg.id} value={pkg.id}>
                                    {pkg.name} — {formatPrice(pkg.price)} ({pkg.max_clinics} clínicas, {pkg.max_users} users)
                                </option>
                            ))}
                        </select>
                    </div>
                </div>

                {/* Totals */}
                <div className="rounded-xl border border-slate-200 bg-white p-5">
                    <h3 className="text-sm font-medium text-slate-500">Total Pendiente</h3>
                    <p className="mt-2 text-2xl font-bold text-amber-600">{formatPrice(totals.total_pending)}</p>
                </div>
                <div className="rounded-xl border border-slate-200 bg-white p-5">
                    <h3 className="text-sm font-medium text-slate-500">Total Vencido</h3>
                    <p className="mt-2 text-2xl font-bold text-red-600">{formatPrice(totals.total_overdue)}</p>
                </div>
                <div className="rounded-xl border border-slate-200 bg-white p-5">
                    <h3 className="text-sm font-medium text-slate-500">Total Pagado</h3>
                    <p className="mt-2 text-2xl font-bold text-emerald-600">{formatPrice(totals.total_paid)}</p>
                </div>
            </div>

            {/* Actions */}
            <div className="mt-6 flex flex-wrap gap-3 rounded-xl border border-slate-200 bg-white p-4">
                <button
                    type="button"
                    onClick={handleGeneratePayment}
                    className="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                >
                    Generar pago manual
                </button>
                <span className="text-sm text-slate-500">Crea un pago inmediato para el período actual.</span>
            </div>

            {/* Pending Payments */}
            <div className="mt-6">
                <div className="flex items-center justify-between">
                    <h2 className="text-xl font-semibold text-slate-900">Pagos Pendientes</h2>
                    {pending_payments.length > 0 && (
                        <span className="rounded-full bg-amber-100 px-3 py-1 text-sm text-amber-700">
                            {pending_payments.length} pendiente(s)
                        </span>
                    )}
                </div>

                <div className="mt-4 overflow-hidden rounded-xl border border-slate-200 bg-white">
                    {pending_payments.length === 0 ? (
                        <div className="py-12 text-center text-slate-400">
                            No hay pagos pendientes.
                        </div>
                    ) : (
                        <table className="w-full text-left text-sm">
                            <thead className="border-b border-slate-200 bg-slate-50 text-xs uppercase tracking-wide text-slate-500">
                                <tr>
                                    <th className="px-4 py-3">Folio</th>
                                    <th className="px-4 py-3">Período</th>
                                    <th className="px-4 py-3">Monto</th>
                                    <th className="px-4 py-3">Vencimiento</th>
                                    <th className="px-4 py-3">Estado</th>
                                    <th className="px-4 py-3">Acciones</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100">
                                {pending_payments.map((payment) => (
                                    <tr key={payment.id} className="hover:bg-slate-50">
                                        <td className="px-4 py-3 font-mono text-slate-600">{payment.uuid.slice(0, 8)}</td>
                                        <td className="px-4 py-3 text-slate-600">
                                            {formatDate(payment.billing_period_start)} - {formatDate(payment.billing_period_end)}
                                        </td>
                                        <td className="px-4 py-3 font-medium">{formatPrice(payment.amount)}</td>
                                        <td className="px-4 py-3">{formatDate(payment.due_date)}</td>
                                        <td className="px-4 py-3">
                                            <span className={`rounded-full border px-2.5 py-0.5 text-xs capitalize ${paymentStatusStyles[payment.status] ?? paymentStatusStyles.pendiente}`}>
                                                {payment.status}
                                            </span>
                                        </td>
                                        <td className="px-4 py-3">
                                            <div className="flex items-center gap-2">
                                                {payment.status === 'pendiente' && payment.mp_preference_id && (
                                                    <span className="rounded-full bg-blue-50 px-2 py-0.5 text-xs text-blue-700">
                                                        MP Ready
                                                    </span>
                                                )}
                                                <button
                                                    type="button"
                                                    onClick={() => handleMarkPaid(payment)}
                                                    className="text-xs font-medium text-slate-600 hover:underline"
                                                >
                                                    Marcar pagado
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    )}
                </div>
            </div>

            {/* Payment History */}
            <div className="mt-6">
                <h2 className="text-xl font-semibold text-slate-900">Historial de Pagos</h2>
                <div className="mt-4 overflow-hidden rounded-xl border border-slate-200 bg-white">
                    {payment_history.length === 0 ? (
                        <div className="py-12 text-center text-slate-400">
                            No hay pagos históricos.
                        </div>
                    ) : (
                        <table className="w-full text-left text-sm">
                            <thead className="border-b border-slate-200 bg-slate-50 text-xs uppercase tracking-wide text-slate-500">
                                <tr>
                                    <th className="px-4 py-3">Folio</th>
                                    <th className="px-4 py-3">Período</th>
                                    <th className="px-4 py-3">Monto</th>
                                    <th className="px-4 py-3">Pagado el</th>
                                    <th className="px-4 py-3">Método</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100">
                                {payment_history.map((payment) => (
                                    <tr key={payment.id} className="hover:bg-slate-50">
                                        <td className="px-4 py-3 font-mono text-slate-600">{payment.uuid.slice(0, 8)}</td>
                                        <td className="px-4 py-3 text-slate-600">
                                            {formatDate(payment.billing_period_start)} - {formatDate(payment.billing_period_end)}
                                        </td>
                                        <td className="px-4 py-3 font-medium">{formatPrice(payment.amount)}</td>
                                        <td className="px-4 py-3">{formatDate(payment.paid_at)}</td>
                                        <td className="px-4 py-3 capitalize text-slate-600">{payment.payment_method ?? '—'}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    )}
                </div>
            </div>

            {/* Confirm Mark Paid Dialog */}
            {confirmPayment && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50">
                    <div className="w-full max-w-md rounded-xl bg-white p-6 shadow-xl">
                        <h3 className="text-lg font-semibold text-slate-900">Confirmar pago manual</h3>
                        <p className="mt-2 text-sm text-slate-600">
                            ¿Marcar el pago <strong className="font-mono">{confirmPayment.uuid.slice(0, 8)}</strong> de {formatPrice(confirmPayment.amount)} como pagado?
                        </p>
                        <p className="mt-2 text-xs text-slate-500">
                            Esto reactivará la clínica si estaba inactiva por morosidad.
                        </p>
                        <div className="mt-6 flex justify-end gap-3">
                            <button
                                type="button"
                                onClick={() => setConfirmPayment(null)}
                                className="rounded-lg border border-slate-300 px-4 py-2 text-sm text-slate-600 hover:bg-slate-50"
                            >
                                Cancelar
                            </button>
                            <button
                                type="button"
                                onClick={confirmMarkPaid}
                                className="rounded-lg bg-emerald-600 px-4 py-2 text-sm font-medium text-white hover:bg-emerald-700"
                            >
                                Confirmar
                            </button>
                        </div>
                    </div>
                </div>
            )}

            {errors && Object.keys(errors).length > 0 && (
                <pre className="mt-4 rounded bg-red-50 p-3 text-xs text-red-600">{JSON.stringify(errors, null, 2)}</pre>
            )}
        </AuthenticatedLayout>
    );
}