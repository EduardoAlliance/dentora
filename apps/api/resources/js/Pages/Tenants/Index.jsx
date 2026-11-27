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

export default function TenantsIndex({ tenants, filters, plans }) {
    const { errors } = usePage().props;
    const [values, setValues] = useState(filters);

    function onFilterChange(e) {
        const { name, value } = e.target;
        setValues((prev) => ({ ...prev, [name]: value }));
    }

    function applyFilters() {
        router.get('/tenants', values, { preserveState: true, replace: true });
    }

    function resetFilters() {
        const empty = { search: '', status: '', plan: '' };
        setValues(empty);
        router.get('/tenants', empty, { preserveState: true, replace: true });
    }

    function confirmDelete(tenant) {
        if (confirm(`¿Eliminar la clínica "${tenant.name}"? Su registro quedará en soft delete.`)) {
            router.delete(`/tenants/${tenant.id}`);
        }
    }

    return (
        <AuthenticatedLayout>
            <div className="flex items-center justify-between">
                <div>
                    <h1 className="text-2xl font-semibold text-slate-900">Tenants</h1>
                    <p className="mt-1 text-sm text-slate-500">Clínicas registradas en la plataforma.</p>
                </div>
                <Link
                    href="/tenants/create"
                    className="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                >
                    + Nueva clínica
                </Link>
            </div>

            <div className="mt-6 flex flex-wrap items-end gap-3 rounded-xl border border-slate-200 bg-white p-4">
                <div className="min-w-48 flex-1">
                    <label className="block text-xs font-medium text-slate-500">Buscar</label>
                    <input
                        type="text"
                        name="search"
                        value={values.search ?? ''}
                        onChange={onFilterChange}
                        placeholder="Nombre, ID o RFC"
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
                        <option value="active">Activo</option>
                        <option value="suspended">Suspendido</option>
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
                            <option key={plan.id} value={plan.slug}>
                                {plan.name}
                            </option>
                        ))}
                    </select>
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
                            <th className="px-4 py-3">Clínica</th>
                            <th className="px-4 py-3">Dominio</th>
                            <th className="px-4 py-3">Plan</th>
                            <th className="px-4 py-3">Estado</th>
                            <th className="px-4 py-3">Estado SaaS</th>
                            <th className="px-4 py-3 text-right">Pagos pendientes</th>
                            <th className="px-4 py-3 text-right">Adeudo SaaS</th>
                            <th className="px-4 py-3 text-right">Usuarios</th>
                            <th className="px-4 py-3 text-right">Pacientes</th>
                            <th className="px-4 py-3 text-right">Acciones</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-slate-100">
                        {tenants.data.map((tenant) => (
                            <tr key={tenant.id} className="hover:bg-slate-50">
                                <td className="px-4 py-3">
                                    <p className="font-medium text-slate-900">{tenant.name}</p>
                                    <p className="text-xs text-slate-400">{new Date(tenant.created_at).toLocaleDateString('es-MX')}</p>
                                </td>
                                <td className="px-4 py-3 text-slate-600">{tenant.domain ?? '—'}</td>
                                <td className="px-4 py-3 capitalize text-slate-600">{tenant.plan}</td>
                                <td className="px-4 py-3">
                                    <span className={`rounded-full border px-2.5 py-0.5 text-xs capitalize ${statusStyles[tenant.status] ?? statusStyles.suspended}`}>
                                        {tenant.status}
                                    </span>
                                </td>
                                <td className="px-4 py-3">
                                    <span className={`rounded-full border px-2.5 py-0.5 text-xs capitalize ${billingStatusStyles[tenant.billing_status] ?? billingStatusStyles.inactive}`}>
                                        {tenant.billing_status ?? '—'}
                                    </span>
                                </td>
                                <td className="px-4 py-3 text-right text-slate-600">
                                    {tenant.pending_payments_count ?? 0}
                                </td>
                                <td className="px-4 py-3 text-right font-medium text-amber-700">
                                    {formatPrice(tenant.pending_payments_amount)}
                                </td>
                                <td className="px-4 py-3 text-right text-slate-600">{tenant.users ?? '—'}</td>
                                <td className="px-4 py-3 text-right text-slate-600">{tenant.patients ?? '—'}</td>
                                <td className="px-4 py-3">
                                    <div className="flex items-center justify-end gap-2">
                                        <Link href={`/tenants/${tenant.id}`} className="text-xs font-medium text-slate-600 hover:underline">
                                            Ver facturación
                                        </Link>
                                        {tenant.status === 'active' ? (
                                            <button
                                                type="button"
                                                onClick={() => router.post(`/tenants/${tenant.id}/suspend`)}
                                                className="text-xs font-medium text-amber-600 hover:underline"
                                            >
                                                Suspender
                                            </button>
                                        ) : (
                                            <button
                                                type="button"
                                                onClick={() => router.post(`/tenants/${tenant.id}/activate`)}
                                                className="text-xs font-medium text-emerald-600 hover:underline"
                                            >
                                                Reactivar
                                            </button>
                                        )}
                                        <Link href={`/tenants/${tenant.id}/edit`} className="text-xs font-medium text-slate-600 hover:underline">
                                            Editar
                                        </Link>
                                        <button
                                            type="button"
                                            onClick={() => confirmDelete(tenant)}
                                            className="text-xs font-medium text-red-600 hover:underline"
                                        >
                                            Eliminar
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        ))}
                        {tenants.data.length === 0 && (
                            <tr>
                                <td colSpan={10} className="px-4 py-10 text-center text-slate-400">
                                    No hay tenants que coincidan con los filtros.
                                </td>
                            </tr>
                        )}
                    </tbody>
                </table>
            </div>

            <PaginationLinks meta={tenants.meta} />

            {errors && Object.keys(errors).length > 0 && (
                <pre className="mt-4 rounded bg-red-50 p-3 text-xs text-red-600">{JSON.stringify(errors, null, 2)}</pre>
            )}
        </AuthenticatedLayout>
    );
}

function formatPrice(value) {
    return new Intl.NumberFormat('es-MX', {
        style: 'currency',
        currency: 'MXN',
    }).format(Number(value ?? 0));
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