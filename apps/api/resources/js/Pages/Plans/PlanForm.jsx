import { router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { Link } from '@inertiajs/react';

export default function PlanForm({ plan = null }) {
    const { features, errors } = usePage().props;

    const [values, setValues] = useState({
        name: plan?.name ?? '',
        slug: plan?.slug ?? '',
        price_mxn: plan?.price_mxn ? String(plan.price_mxn) : '',
        is_active: plan ? plan.is_active : true,
        limits: {
            max_branches: plan?.limits?.max_branches ? String(plan.limits.max_branches) : '',
            max_users: plan?.limits?.max_users ? String(plan.limits.max_users) : '',
            max_patients: plan?.limits?.max_patients ? String(plan.limits.max_patients) : '',
            features: plan?.limits?.features ?? [],
        },
    });

    function handleInput(e) {
        const { name, value } = e.target;
        if (name.startsWith('limits.')) {
            const key = name.replace('limits.', '');
            setValues((prev) => ({
                ...prev,
                limits: { ...prev.limits, [key]: key === 'features' ? null : value },
            }));
        } else {
            setValues((prev) => ({ ...prev, [name]: value }));
        }
    }

    function toggleFeature(feature) {
        setValues((prev) => {
            const current = prev.limits.features ?? [];
            const next = current.includes(feature)
                ? current.filter((f) => f !== feature)
                : [...current, feature];
            return { ...prev, limits: { ...prev.limits, features: next } };
        });
    }

    function handleSubmit(e) {
        e.preventDefault();
        if (plan) {
            router.put(`/plans/${plan.id}`, values);
        } else {
            router.post('/plans', values);
        }
    }

    const errorKeys = ['name', 'slug', 'price_mxn', 'limits.max_branches', 'limits.max_users', 'limits.max_patients', 'limits.features'];

    return (
        <form onSubmit={handleSubmit} className="mt-6 max-w-2xl space-y-5">
            <div className="rounded-xl border border-slate-200 bg-white p-6">
                <div className="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label className="block text-sm font-medium text-slate-700">Nombre</label>
                        <input type="text" name="name" value={values.name} onChange={handleInput} className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-500 focus:outline-none" />
                        {errors.name && <p className="mt-1 text-sm text-red-600">{errors.name}</p>}
                    </div>
                    <div>
                        <label className="block text-sm font-medium text-slate-700">Slug</label>
                        <input type="text" name="slug" value={values.slug} onChange={handleInput} className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-500 focus:outline-none" />
                        {errors.slug && <p className="mt-1 text-sm text-red-600">{errors.slug}</p>}
                    </div>
                </div>

                <div className="mt-4 grid gap-4 sm:grid-cols-2">
                    <div>
                        <label className="block text-sm font-medium text-slate-700">Precio (MXN / mes)</label>
                        <input type="number" step="0.01" min="0" name="price_mxn" value={values.price_mxn} onChange={handleInput} className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-500 focus:outline-none" />
                        {errors.price_mxn && <p className="mt-1 text-sm text-red-600">{errors.price_mxn}</p>}
                    </div>
                    <div className="flex items-end pb-2">
                        <label className="flex items-center gap-2 text-sm text-slate-700">
                            <input type="checkbox" checked={values.is_active} onChange={(e) => setValues((prev) => ({ ...prev, is_active: e.target.checked }))} className="rounded border-slate-300" />
                            Plan activo
                        </label>
                    </div>
                </div>
            </div>

            <div className="rounded-xl border border-slate-200 bg-white p-6">
                <h2 className="text-sm font-semibold text-slate-700">Límites <span className="font-normal text-slate-400">(vacío = ilimitado)</span></h2>
                <div className="mt-4 grid gap-4 sm:grid-cols-3">
                    {['max_branches', 'max_users', 'max_patients'].map((key) => (
                        <div key={key}>
                            <label className="block text-sm font-medium text-slate-700 capitalize">{key.replace('_', ' ')}</label>
                            <input type="number" min="0" name={`limits.${key}`} value={values.limits[key]} onChange={handleInput} className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-500 focus:outline-none" />
                            {errors[`limits.${key}`] && <p className="mt-1 text-sm text-red-600">{errors[`limits.${key}`]}</p>}
                        </div>
                    ))}
                </div>
            </div>

            <div className="rounded-xl border border-slate-200 bg-white p-6">
                <h2 className="text-sm font-semibold text-slate-700">Features del plan</h2>
                <div className="mt-4 grid gap-2 sm:grid-cols-2">
                    {features.map((feature) => (
                        <label key={feature} className="flex items-center gap-2 text-sm text-slate-700">
                            <input
                                type="checkbox"
                                checked={(values.limits.features ?? []).includes(feature)}
                                onChange={() => toggleFeature(feature)}
                                className="rounded border-slate-300"
                            />
                            {feature.replace('_', ' ')}
                        </label>
                    ))}
                </div>
                {errors['limits.features'] && <p className="mt-1 text-sm text-red-600">{errors['limits.features']}</p>}
            </div>

            <div className="flex items-center gap-3">
                <button type="submit" className="rounded-lg bg-slate-900 px-5 py-2 text-sm font-medium text-white hover:bg-slate-800">
                    {plan ? 'Guardar cambios' : 'Crear plan'}
                </button>
                <Link href="/plans" className="text-sm text-slate-500 hover:underline">Cancelar</Link>
            </div>

            {errorKeys.some((k) => errors?.[k]) && (
                <pre className="rounded bg-red-50 p-3 text-xs text-red-600">{JSON.stringify(errors, null, 2)}</pre>
            )}
        </form>
    );
}