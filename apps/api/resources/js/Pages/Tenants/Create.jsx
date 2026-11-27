import { Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import AuthenticatedLayout from '../../Layouts/AuthenticatedLayout';

const empty = {
    name: '',
    rfc: '',
    domain: '',
    plan_id: '',
    package_id: '',
    settings: { timezone: 'America/Mexico_City' },
    admin_name: '',
    admin_email: '',
    admin_password: '',
    admin_password_confirmation: '',
};

export default function TenantsCreate({ plans, packages }) {
    const { errors } = usePage().props;
    const [values, setValues] = useState(empty);
    const [submitting, setSubmitting] = useState(false);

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
        setSubmitting(true);
        router.post('/tenants', values, {
            onFinish: () => setSubmitting(false),
        });
    }

    return (
        <AuthenticatedLayout>
            <div className="flex items-center gap-3">
                <Link href="/tenants" className="text-sm text-slate-500 hover:underline">← Tenants</Link>
                <h1 className="text-2xl font-semibold text-slate-900">Nueva clínica</h1>
            </div>
            <p className="mt-1 text-sm text-slate-500">
                Al crear la clínica se provisiona su base de datos, se corren las migraciones y se crea el admin inicial.
            </p>

            <form onSubmit={handleSubmit} className="mt-6 max-w-2xl space-y-6">
                <Section title="1 · Datos de la clínica">
                    <TextField label="Nombre de la clínica" name="name" value={values.name} onChange={handleChange} errors={errors} required />
                    <div className="grid gap-4 sm:grid-cols-2">
                        <TextField label="RFC (opcional)" name="rfc" value={values.rfc} onChange={handleChange} errors={errors} />
                        <div>
                            <label className="block text-sm font-medium text-slate-700">
                                Dominio <span className="text-slate-400">(ej: mi-clinica.dental-system.test)</span>
                            </label>
                            <input
                                type="text"
                                name="domain"
                                value={values.domain}
                                onChange={handleChange}
                                className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-500 focus:outline-none"
                            />
                            <ErrorMsg name="domain" errors={errors} />
                        </div>
                    </div>
                </Section>

                <Section title="2 · Plan y sucursal">
                    <div className="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label className="block text-sm font-medium text-slate-700">Plan (features)</label>
                            <select
                                name="plan_id"
                                value={values.plan_id}
                                onChange={handleChange}
                                className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-500 focus:outline-none"
                            >
                                <option value="">Selecciona un plan</option>
                                {plans.map((plan) => (
                                    <option key={plan.id} value={plan.id}>
                                        {plan.name} — ${plan.price_mxn} MXN/mes
                                    </option>
                                ))}
                            </select>
                            <ErrorMsg name="plan_id" errors={errors} />
                        </div>
                        <div>
                            <label className="block text-sm font-medium text-slate-700">Plan SaaS (facturación)</label>
                            <select
                                name="package_id"
                                value={values.package_id}
                                onChange={handleChange}
                                className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-500 focus:outline-none"
                            >
                                <option value="">Selecciona un plan SaaS</option>
                                {packages.map((pkg) => (
                                    <option key={pkg.id} value={pkg.id}>
                                        {pkg.name} — {pkg.price} MXN/mes ({pkg.max_clinics} clínicas, {pkg.max_users} users)
                                    </option>
                                ))}
                            </select>
                            <ErrorMsg name="package_id" errors={errors} />
                        </div>
                    </div>
                </Section>

                <Section title="3 · Administrador inicial">
                    <div className="grid gap-4 sm:grid-cols-2">
                        <TextField label="Nombre completo" name="admin_name" value={values.admin_name} onChange={handleChange} errors={errors} required />
                        <TextField label="Correo electrónico" type="email" name="admin_email" value={values.admin_email} onChange={handleChange} errors={errors} required />
                        <TextField label="Contraseña" type="password" name="admin_password" value={values.admin_password} onChange={handleChange} errors={errors} required />
                        <TextField label="Confirmar contraseña" type="password" name="admin_password_confirmation" value={values.admin_password_confirmation} onChange={handleChange} errors={errors} required />
                    </div>
                </Section>

                <div className="flex items-center gap-3">
                    <button
                        type="submit"
                        disabled={submitting}
                        className="rounded-lg bg-slate-900 px-5 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                    >
                        {submitting ? 'Creando clínica…' : 'Crear clínica'}
                    </button>
                    <Link href="/tenants" className="text-sm text-slate-500 hover:underline">Cancelar</Link>
                </div>
            </form>
        </AuthenticatedLayout>
    );
}

function Section({ title, children }) {
    return (
        <div className="rounded-xl border border-slate-200 bg-white p-5">
            <h2 className="text-sm font-semibold text-slate-700">{title}</h2>
            <div className="mt-4">{children}</div>
        </div>
    );
}

function TextField({ label, name, value, onChange, errors, type = 'text', required = false }) {
    return (
        <div>
            <label className="block text-sm font-medium text-slate-700">{label}{required && <span className="text-red-500"> *</span>}</label>
            <input
                type={type}
                name={name}
                value={value}
                onChange={onChange}
                className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-500 focus:outline-none"
            />
            <ErrorMsg name={name} errors={errors} />
        </div>
    );
}

function ErrorMsg({ name, errors }) {
    if (!errors?.[name]) return null;
    return <p className="mt-1 text-sm text-red-600">{errors[name]}</p>;
}