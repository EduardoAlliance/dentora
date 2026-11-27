import { Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import AuthenticatedLayout from '../../Layouts/AuthenticatedLayout';

const statusStyles = {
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

export default function SaasPaymentsIndex({ payments, filters, tenants, statuses }) {
    const { errors } = usePage().props;
    const [values, setValues] = useState(filters);

    function onFilterChange(e) {
        const { name, value } = e.target;
        setValues((prev) => ({ ...prev, [name]: value }));
    }

    function applyFilters() {
        router.get('/saas-payments', values, { preserveState: true, replace: true });
    }

    function resetFilters() {
        const empty = { status: '', tenant_id: '', date_from: '', date_to: '', search: '' };
        setValues(empty);
        router.get('/saas-payments', empty, { preserveState: true, replace: true });
    }

    return (
        <AuthenticatedLayout>
            <div className="flex items-center justify-between">
                <div>
                    <h1 className="text-2xl font-semibold text-slate-900">Pagos SaaS</h1>
                    <p className="mt-1 text-sm text-slate-500">Vista global de todos los pagos de suscripción.</p>
                </div>
            </div>

            <div className="mt-6 flex flex-wrap items-end gap-3 rounded-xl border border-slate-200 bg-white p-4">
                <div className="min-w-48 flex-1">
                    <label className="block text-xs font-medium text-slate-500">Buscar</label>
                    <input
                        type="text"
                        name="search"
                        value={values.search ?? ''}
                        onChange={onFilterChange}
                        placeholder="Folio, clínica..."
                        className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-500 focus:outline-none"
                    />
                </div>
                <div>
                    <label className="block text-xs font-medium text-slate-500">Estado</label>
                    <select
                        name="status"
                        value={values.status ?? ''}
                        onChange={onFilterChange}
                        className="mt-1 rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-500 focus:outline-none"
                    >
                        <option value="">Todos</option>
                        {Object.entries(statuses).map(([key, label]) => (
                            <option key={key} value={key}>
                                {label}
                            </option>
                        ))}
                    </select>
                </div>
                <div>
                    <label className="block text-xs font-medium text-slate-500">Clínica</label>
                    <select
                        name="tenant_id"
                        value={values.tenant_id ?? ''}
                        onChange={onFilterChange}
                        className="mt-1 rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-500 focus:outline-none"
                    >
                        <option value="">Todas</option>
                        {tenants.map((tenant) => (
                            <option key={tenant.id} value={tenant.id}>
                                {tenant.name}
                            </option>
                        ))}
                    </select>
                </div>
                <div className="grid gap-1.5 md:grid-cols-2">
                    <div>
                        <label className="block text-xs font-medium text-slate-500">Desde</label>
                        <input
                            type="date"
                            name="date_from"
                            value={values.date_from ?? ''}
                            onChange={onFilterChange}
                            className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </div>
                    <div>
                        <label className="block text-xs font-medium text-slate-500">Hasta</label>
                        <input
                            type="date"
                            name="date_to"
                            value={values.date_to ?? ''}
                            onChange={onFilterChange}
                            className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </div>
                </div>
                <div className="flex gap-2">
                    <button
                        type="button"
                        onClick={applyFilters}
                        className="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                    >
                        Filtrar
                    </button>
                    <button
                        type="button"
                        onClick={resetFilters}
                        className="rounded-lg border border-slate-300 px-4 py-2 text-sm text-slate-600 hover:bg-slate-50"
                    >
                        Limpiar
                    </button>
                </div>
            </div>

            <div className="mt-6 overflow-hidden rounded-xl border border-slate-200 bg-white">
                <table className="w-full text-left text-sm">
                    <thead className="border-b border-slate-200 bg-slate-50 text-xs uppercase tracking-wide text-slate-500">
                        <tr>
                            <th className="px-4 py-3">Folio</th>
                            <th className="px-4 py-3">Clínica</th>
                            <th className="px-4 py-3">Período</th>
                            <th className="px-4 py-3">Monto</th>
                            <th className="px-4 py-3">Vencimiento</th>
                            <th className="px-4 py-3">Estado</th>
                            <th className="px-4 py-3">Método</th>
                            <th className="px-4 py-3">Creado</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-slate-100">
                        {payments.data.map((payment) => (
                            <tr key={payment.id} className="hover:bg-slate-50">
                                <td className="px-4 py-3 font-mono text-slate-600">{payment.uuid.slice(0, 8)}</td>
                                <td className="px-4 py-3">
                                    <Link href={`/tenants/${payment.tenant.id}`} className="font-medium text-slate-900 hover:underline">
                                        {payment.tenant.name}
                                    </Link>
                                </td>
                                <td className="px-4 py-3 text-slate-600">
                                    {formatDate(payment.billing_period_start)} - {formatDate(payment.billing_period_end)}
                                </td>
                                <td className="px-4 py-3 font-medium">{formatPrice(payment.amount)}</td>
                                <td className="px-4 py-3">{formatDate(payment.due_date)}</td>
                                <td className="px-4 py-3">
                                    <span className={`rounded-full border px-2.5 py-0.5 text-xs capitalize ${statusStyles[payment.status] ?? statusStyles.pendiente}`}>
                                        {payment.status}
                                    </span>
                                </td>
                                <td className="px-4 py-3 capitalize text-slate-600">{payment.payment_method ?? '—'}</td>
                                <td className="px-4 py-3 text-slate-500">{formatDate(payment.created_at)}</td>
                            </tr>
                        ))}
                        {payments.data.length === 0 && (
                            <tr>
                                <td colSpan={8} className="px-4 py-10 text-center text-slate-400">
                                    No hay pagos que coincidan con los filtros.
                                </td>
                            </tr>
                        )}
                    </tbody>
                </table>
            </div>

            <PaginationLinks meta={payments.meta} />

            {errors && Object.keys(errors).length > 0 && (
                <pre className="mt-4 rounded bg-red-50 p-3 text-xs text-red-600">{JSON.stringify(errors, null, 2)}</pre>
            )}
        </AuthenticatedLayout>
    );
}

function PaginationLinks({ meta }) {
    if (!meta || meta.last_page <= 1) return null;

    return (
        <div className="mt-4 flex items-center justify-between text-sm">
            <span className="text-slate-500">
                Página {meta.current_page} de {meta.last_page}
            </span>
            <div className="flex gap-2">
                {meta.links.map((link, i) => (
                    <span key={i}>
                        {link.url ? (
                            <a
                                href={link.url}
                                className={`rounded-lg px-3 py-1.5 ${link.active ? 'bg-slate-900 text-white' : 'border border-slate-300 text-slate-600 hover:bg-slate-50'}`}
                                dangerouslySetInnerHTML={{ __html: link.label }}
                            />
                        ) : (
                            <span
                                className="rounded-lg border border-slate-200 px-3 py-1.5 text-slate-400"
                                dangerouslySetInnerHTML={{ __html: link.label }}
                            />
                        )}
                    </span>
                ))}
            </div>
        </div>
    );
}