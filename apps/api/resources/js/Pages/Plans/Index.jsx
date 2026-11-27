import { Link, router } from '@inertiajs/react';
import AuthenticatedLayout from '../../Layouts/AuthenticatedLayout';

export default function PlansIndex({ plans, filters }) {
    function confirmDelete(plan) {
        if (confirm(`¿Eliminar el plan "${plan.name}"?`)) {
            router.delete(`/plans/${plan.id}`);
        }
    }

    return (
        <AuthenticatedLayout>
            <div className="flex items-center justify-between">
                <div>
                    <h1 className="text-2xl font-semibold text-slate-900">Planes</h1>
                    <p className="mt-1 text-sm text-slate-500">Planes de suscripción del SaaS.</p>
                </div>
                <Link href="/plans/create" className="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800">
                    + Nuevo plan
                </Link>
            </div>

            <div className="mt-6 overflow-hidden rounded-xl border border-slate-200 bg-white">
                <table className="w-full text-left text-sm">
                    <thead className="border-b border-slate-200 bg-slate-50 text-xs uppercase tracking-wide text-slate-500">
                        <tr>
                            <th className="px-4 py-3">Plan</th>
                            <th className="px-4 py-3 text-right">Precio</th>
                            <th className="px-4 py-3 text-right">Suscripciones</th>
                            <th className="px-4 py-3">Features</th>
                            <th className="px-4 py-3">Estado</th>
                            <th className="px-4 py-3 text-right">Acciones</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-slate-100">
                        {plans.data.map((plan) => (
                            <tr key={plan.id} className="hover:bg-slate-50">
                                <td className="px-4 py-3 font-medium text-slate-900">{plan.name}</td>
                                <td className="px-4 py-3 text-right text-slate-600">${Number(plan.price_mxn).toLocaleString('es-MX')} MXN</td>
                                <td className="px-4 py-3 text-right text-slate-600">{plan.subscriptions_count}</td>
                                <td className="px-4 py-3">
                                    <span className="text-xs text-slate-500">{(plan.limits?.features ?? []).length} features</span>
                                </td>
                                <td className="px-4 py-3">
                                    <span className={`rounded-full border px-2.5 py-0.5 text-xs ${plan.is_active ? 'border-emerald-200 bg-emerald-50 text-emerald-700' : 'border-slate-200 bg-slate-50 text-slate-500'}`}>
                                        {plan.is_active ? 'Activo' : 'Inactivo'}
                                    </span>
                                </td>
                                <td className="px-4 py-3">
                                    <div className="flex items-center justify-end gap-2">
                                        <Link href={`/plans/${plan.id}/edit`} className="text-xs font-medium text-slate-600 hover:underline">Editar</Link>
                                        <button type="button" onClick={() => confirmDelete(plan)} className="text-xs font-medium text-red-600 hover:underline">Eliminar</button>
                                    </div>
                                </td>
                            </tr>
                        ))}
                        {plans.data.length === 0 && (
                            <tr>
                                <td colSpan={6} className="px-4 py-10 text-center text-slate-400">No hay planes registrados.</td>
                            </tr>
                        )}
                    </tbody>
                </table>
            </div>
        </AuthenticatedLayout>
    );
}