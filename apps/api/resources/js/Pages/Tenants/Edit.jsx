import { Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import AuthenticatedLayout from '../../Layouts/AuthenticatedLayout';

export default function TenantsEdit({ tenant, plans, packages }) {
    const { errors } = usePage().props;
    const [values, setValues] = useState({
        name: tenant.name,
        rfc: tenant.rfc ?? '',
        plan_id: tenant.plan_id ?? '',
        package_id: tenant.package_id ?? '',
        status: tenant.status,
        settings: { timezone: tenant.settings?.timezone ?? 'America/Mexico_City' },
    });

    function handleChange(e) {
        const { name, value } = e.target;
        if (name.startsWith('settings.')) {
            const key = name.replace('settings.', '');
            setValues((prev) => ({ ...prev, settings: { ...prev.settings, [key]: value } }));
        } else {
            setValues((prev) => ({ ...prev, [name]: value }));
        }
    }

    function handleSubmit(e) {
        e.preventDefault();
        router.put(`/tenants/${tenant.id}`, values);
    }

    return (
        <AuthenticatedLayout>
            <div className="flex items-center gap-3">
                <Link href="/tenants" className="text-sm text-slate-500 hover:underline">← Tenants</Link>
                <h1 className="text-2xl font-semibold text-slate-900">Editar clínica</h1>
            </div>

            <form onSubmit={handleSubmit} className="mt-6 max-w-xl space-y-5 rounded-xl border border-slate-200 bg-white p-6">
                <div>
                    <label className="block text-sm font-medium text-slate-700">Nombre de la clínica</label>
                    <input
                        type="text"
                        name="name"
                        value={values.name}
                        onChange={handleChange}
                        className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-500 focus:outline-none"
                    />
                    {errors.name && <p className="mt-1 text-sm text-red-600">{errors.name}</p>}
                </div>

                <div>
                    <label className="block text-sm font-medium text-slate-700">RFC</label>
                    <input
                        type="text"
                        name="rfc"
                        value={values.rfc}
                        onChange={handleChange}
                        className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-500 focus:outline-none"
                    />
                    {errors.rfc && <p className="mt-1 text-sm text-red-600">{errors.rfc}</p>}
                </div>

                <div className="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label className="block text-sm font-medium text-slate-700">Plan</label>
                        <select
                            name="plan_id"
                            value={values.plan_id}
                            onChange={handleChange}
                            className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-500 focus:outline-none"
                        >
                            {plans.map((plan) => (
                                <option key={plan.id} value={plan.id}>
                                    {plan.name}
                                </option>
                            ))}
                        </select>
                        {errors.plan_id && <p className="mt-1 text-sm text-red-600">{errors.plan_id}</p>}
                    </div>
                    <div>
                        <label className="block text-sm font-medium text-slate-700">Plan SaaS (facturación)</label>
                        <select
                            name="package_id"
                            value={values.package_id}
                            onChange={handleChange}
                            className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-500 focus:outline-none"
                        >
                            <option value="">Sin plan SaaS</option>
                            {packages.map((pkg) => (
                                <option key={pkg.id} value={pkg.id}>
                                    {pkg.name} — {pkg.price} MXN/mes
                                </option>
                            ))}
                        </select>
                        {errors.package_id && <p className="mt-1 text-sm text-red-600">{errors.package_id}</p>}
                    </div>
                </div>

                <div className="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label className="block text-sm font-medium text-slate-700">Estado</label>
                        <select
                            name="status"
                            value={values.status}
                            onChange={handleChange}
                            className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-500 focus:outline-none"
                        >
                            <option value="active">Activo</option>
                            <option value="suspended">Suspendido</option>
                        </select>
                    </div>
                    <div>
                        <label className="block text-sm font-medium text-slate-700">Zona horaria</label>
                        <select
                            name="settings.timezone"
                            value={values.settings.timezone}
                            onChange={handleChange}
                            className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-500 focus:outline-none"
                        >
                            <option value="America/Mexico_City">America/Mexico_City</option>
                            <option value="America/Monterrey">America/Monterrey</option>
                            <option value="America/Tijuana">America/Tijuana</option>
                        </select>
                    </div>
                </div>

                <div className="flex items-center gap-3">
                    <button type="submit" className="rounded-lg bg-slate-900 px-5 py-2 text-sm font-medium text-white hover:bg-slate-800">
                        Guardar cambios
                    </button>
                    <Link href="/tenants" className="text-sm text-slate-500 hover:underline">Cancelar</Link>
                </div>
            </form>
        </AuthenticatedLayout>
    );
}