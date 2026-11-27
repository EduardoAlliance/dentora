import { router, usePage } from '@inertiajs/react';
import { useState } from 'react';

export default function ForgotPassword() {
    const { errors, flash } = usePage().props;
    const [email, setEmail] = useState('');

    function handleSubmit(e) {
        e.preventDefault();
        router.post('/forgot-password', { email }, { preserveScroll: true });
    }

    return (
        <div className="flex min-h-screen items-center justify-center bg-slate-100 px-4">
            <form onSubmit={handleSubmit} className="w-full max-w-sm rounded-xl bg-white p-8 shadow-sm">
                <h1 className="text-2xl font-bold text-slate-900">Recuperar contraseña</h1>
                <p className="mt-1 text-sm text-slate-500">
                    Ingresa tu correo y te enviaremos un enlace para restablecerla.
                </p>

                {flash?.status && (
                    <p className="mt-4 rounded-lg bg-emerald-50 px-3 py-2 text-sm text-emerald-700">{flash.status}</p>
                )}

                <div className="mt-6">
                    <label htmlFor="email" className="block text-sm font-medium text-slate-700">
                        Correo electrónico
                    </label>
                    <input
                        id="email"
                        name="email"
                        type="email"
                        value={email}
                        onChange={(e) => setEmail(e.target.value)}
                        className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-500 focus:outline-none"
                    />
                    {errors.email && <p className="mt-1 text-sm text-red-600">{errors.email}</p>}
                </div>

                <button
                    type="submit"
                    className="mt-6 w-full rounded-lg bg-slate-900 py-2 text-sm font-medium text-white hover:bg-slate-800"
                >
                    Enviar enlace
                </button>

                <a href="/login" className="mt-4 block text-center text-sm text-slate-600 hover:underline">
                    Volver al inicio de sesión
                </a>
            </form>
        </div>
    );
}