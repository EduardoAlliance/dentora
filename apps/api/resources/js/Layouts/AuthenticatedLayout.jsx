import { Link, router, usePage } from '@inertiajs/react';

const navItems = [
    { label: 'Dashboard', href: '/dashboard' },
    { label: 'Tenants', href: '/tenants' },
    { label: 'Planes', href: '/plans' },
    { label: 'Suscripciones', href: '/subscriptions' },
];

export default function AuthenticatedLayout({ children }) {
    const { auth, flash } = usePage().props;
    const url = usePage().url;
    const user = auth?.user;

    function handleLogout() {
        router.post('/logout');
    }

    function isActive(href) {
        if (href === '/tenants') return url.startsWith('/tenants');
        if (href === '/plans') return url.startsWith('/plans');
        if (href === '/subscriptions') return url.startsWith('/subscriptions');
        return url === href;
    }

    return (
        <div className="min-h-screen bg-slate-100">
            <aside className="fixed inset-y-0 left-0 w-64 bg-slate-900 text-white">
                <div className="flex h-16 items-center px-6">
                    <span className="text-lg font-semibold">🦷 SGD · Super Admin</span>
                </div>

                <nav className="mt-4 space-y-1 px-3">
                    {navItems.map((item) => (
                        <Link
                            key={item.href}
                            href={item.href}
                            className={`block rounded-md px-3 py-2 text-sm ${
                                isActive(item.href)
                                    ? 'bg-slate-800 font-medium text-white'
                                    : 'text-slate-300 hover:bg-slate-800 hover:text-white'
                            }`}
                        >
                            {item.label}
                        </Link>
                    ))}
                </nav>
            </aside>

            <div className="pl-64">
                <header className="flex h-16 items-center justify-between border-b border-slate-200 bg-white px-6">
                    <div />
                    <div className="flex items-center gap-4">
                        <span className="text-sm text-slate-600">{user?.name} · {user?.email}</span>
                        <button
                            type="button"
                            onClick={handleLogout}
                            className="text-sm font-medium text-red-600 hover:underline"
                        >
                            Cerrar sesión
                        </button>
                    </div>
                </header>

                <main className="p-6">
                    {flash?.status && (
                        <div className="mb-4 rounded-lg bg-emerald-50 px-4 py-3 text-sm text-emerald-700 border border-emerald-200">
                            {flash.status}
                        </div>
                    )}
                    {flash?.error && (
                        <div className="mb-4 rounded-lg bg-red-50 px-4 py-3 text-sm text-red-700 border border-red-200">
                            {flash.error}
                        </div>
                    )}
                    {children}
                </main>
            </div>
        </div>
    );
}