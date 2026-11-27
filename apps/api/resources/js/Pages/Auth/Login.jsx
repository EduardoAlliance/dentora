import { router, usePage } from '@inertiajs/react';
import { useState } from 'react';

export default function Login() {
    const { errors, flash } = usePage().props;
    const [values, setValues] = useState({ email: '', password: '', remember: false });

    function handleChange(e) {
        const { name, value, type, checked } = e.target;
        setValues((prev) => ({ ...prev, [name]: type === 'checkbox' ? checked : value }));
    }

    function handleSubmit(e) {
        e.preventDefault();
        router.post('/login', values, { preserveScroll: true });
    }

    return (
        <div className="flex min-h-screen items-center justify-center bg-slate-100 px-4">
            <form onSubmit={handleSubmit} className="w-full max-w-sm rounded-xl bg-white p-8 shadow-sm">
                <h1 className="text-2xl font-bold text-slate-900">Iniciar sesión</h1>
                <p className="mt-1 text-sm text-slate-500">Panel de administración del sistema</p>

                {flash?.status && (
                    <p className="mt-4 rounded-lg bg-emerald-50 px-3 py-2 text-sm text-emerald-700">{flash.status}</p>
                )}

                <div className="mt-6 space-y-4">
                    <div>
                        <label htmlFor="email" className="block text-sm font-medium text-slate-700">
                            Correo electrónico
                        </label>
                        <input
                            id="email"
                            name="email"
                            type="email"
                            value={values.email}
                            onChange={handleChange}
                            className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-500 focus:outline-none"
                        />
                        {errors.email && <p className="mt-1 text-sm text-red-600">{errors.email}</p>}
                    </div>

                    <div>
                        <label htmlFor="password" className="block text-sm font-medium text-slate-700">
                            Contraseña
                        </label>
                        <input
                            id="password"
                            name="password"
                            type="password"
                            value={values.password}
                            onChange={handleChange}
                            className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-500 focus:outline-none"
                        />
                        {errors.password && <p className="mt-1 text-sm text-red-600">{errors.password}</p>}
                    </div>

                    <label className="flex items-center gap-2 text-sm text-slate-600">
                        <input
                            type="checkbox"
                            name="remember"
                            checked={values.remember}
                            onChange={handleChange}
                            className="rounded border-slate-300"
                        />
                        Recordarme
                    </label>
                </div>

                <button
                    type="submit"
                    className="mt-6 w-full rounded-lg bg-slate-900 py-2 text-sm font-medium text-white hover:bg-slate-800"
                >
                    Entrar
                </button>

                <a href="/forgot-password" className="mt-4 block text-center text-sm text-slate-600 hover:underline">
                    ¿Olvidaste tu contraseña?
                </a>
            </form>
        </div>
    );
}