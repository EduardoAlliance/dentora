import { router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import AuthenticatedLayout from '../../Layouts/AuthenticatedLayout';

const statusLabels = {
    active: 'Activa',
    trialing: 'Prueba',
    past_due: 'Vencida',
    cancelled: 'Cancelada',
};

function localDate(value) {
    if (!value) return '—';
    return new Date(value.replace(' ', 'T')).toLocaleDateString('es-MX');
}

export default function SubscriptionsIndex({ subscriptions, filters, plans }) {
    const [values, setValues] = useState(filters);

    function onFilterChange(e) {
        const { name, value } = e.target;
        setValues((prev) => ({ ...prev, [name]: value }));
    }

    function applyFilters() {
        router.get('/subscriptions', values, { preserveState: true, replace: true });
    }

    return (
        <AuthenticatedLayout>
            <h1 className="text-2xl font-semibold text-slate-900">Suscripciones</h1>
            <p className="mt-1 text-sm text-slate-500">Vista de lectura de las suscripciones activas y pasadas.</p>

            <div className="mt-6 flex flex-wrap items-end gap-3 rounded-xl border border-slate-200 bg-white p-4">
                <div>
                    <label className="block text-xs font-medium text-slate-500">Estado</label>
                    <select
                        name="status"
                        value={values.status ?? ''}
                        onChange={onFilterChange}
                        className="mt-1 rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-500 focus:outline-none"
                    >
                        <option value="">Todos</option>
                        <option value="active">Activa</option>
                        <option value="trialing">Prueba</option>
                        <option value="past_due">Vencida</option>
                        <option value="cancelled">Cancelada</option>
                    </select>
                </div>
                <div>
                    <label className="block text-xs font-medium text-slate-500">Plan</label>
                    <select
                        name="plan"
                        value={values.plan ?? ''}
                        onChange={onFilterChange}
                        className="mt-1 rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-500 focus:outline-none"
                    >
                        <option value="">Todos</option>
                        {plans.map((plan) => (
                            <option key={plan.id} value={plan.id}>{plan.name}</option>
                        ))}
                    </select>
                </div>
                <button
                    type="button"
                    onClick={applyFilters}
                    className="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                >
                    Filtrar
                </button>
            </div>

            <div className="mt-6 overflow-hidden rounded-xl border border-slate-200 bg-white">
                <table className="w-full text-left text-sm">
                    <thead className="border-b border-slate-200 bg-slate-50 text-xs uppercase tracking-wide text-slate-500">
                        <tr>
                            <th className="px-4 py-3">Clínica</th>
                            <th className="px-4 py-3">Plan</th>
                            <th className="px-4 py-3">Estado</th>
                            <th className="px-4 py-3">Fin de prueba</th>
                            <th className="px-4 py-3">Creada</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-slate-100">
                        {subscriptions.data.map((subscription) => (
                            <tr key={subscription.id} className="hover:bg-slate-50">
                                <td className="px-4 py-3 font-medium text-slate-900">{subscription.tenant?.name ?? '—'}</td>
                                <td className="px-4 py-3 text-slate-600">{subscription.plan?.name ?? '—'} ({subscription.plan?.price_mxn ? `$${subscription.plan.price_mxn} MXN` : '—'})</td>
                                <td className="px-4 py-3">
                                    <span className={`rounded-full border px-2.5 py-0.5 text-xs capitalize ${
                                        subscription.status === 'active'
                                            ? 'border-emerald-200 bg-emerald-50 text-emerald-700'
                                            : subscription.status === 'trialing'
                                                ? 'border-blue-200 bg-blue-50 text-blue-700'
                                                : 'border-slate-200 bg-slate-50 text-slate-500'
                                    }`}>
                                        {statusLabels[subscription.status] ?? subscription.status}
                                    </span>
                                </td>
                                <td className="px-4 py-3 text-slate-600">{localDate(subscription.trial_ends_at)}</td>
                                <td className="px-4 py-3 text-slate-400">{localDate(subscription.created_at)}</td>
                            </tr>
                        ))}
                        {subscriptions.data.length === 0 && (
                            <tr>
                                <td colSpan={5} className="px-4 py-10 text-center text-slate-400">No hay suscripciones que coincidan.</td>
                            </tr>
                        )}
                    </tbody>
                </table>
            </div>
        </AuthenticatedLayout>
    );
}