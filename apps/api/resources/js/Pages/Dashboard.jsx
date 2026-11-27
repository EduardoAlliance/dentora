import { Link } from '@inertiajs/react';
import AuthenticatedLayout from '../Layouts/AuthenticatedLayout';

export default function Dashboard({ stats }) {
    const money = new Intl.NumberFormat('es-MX', {
        style: 'currency',
        currency: 'MXN',
        maximumFractionDigits: 0,
    });

    const cards = [
        { label: 'Tenants activos', value: stats.total_active, sub: `${stats.total_tenants} en total` },
        { label: 'MRR', value: money.format(stats.mrr_mxn), sub: `${stats.trialing_count} en periodo de prueba` },
        { label: 'Creados últimos 30 días', value: stats.created_last_30_days },
        { label: 'Planes', value: stats.plans.length },
    ];

    const paymentStatusStyles = {
        pendiente: 'bg-amber-50 text-amber-700 border-amber-200',
        vencido: 'bg-red-50 text-red-700 border-red-200',
        fallido: 'bg-red-50 text-red-700 border-red-200',
        pagado: 'bg-emerald-50 text-emerald-700 border-emerald-200',
    };

    const date = (value) => value
        ? new Intl.DateTimeFormat('es-MX', { dateStyle: 'medium' }).format(new Date(value))
        : '—';

    return (
        <AuthenticatedLayout>
            <h1 className="text-2xl font-semibold text-slate-900">Dashboard</h1>
            <p className="mt-1 text-sm text-slate-500">Métricas generales del SaaS.</p>

            <div className="mt-6 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                {cards.map((card) => (
                    <div key={card.label} className="rounded-xl border border-slate-200 bg-white p-5">
                        <p className="text-sm text-slate-500">{card.label}</p>
                        <p className="mt-2 text-3xl font-bold text-slate-900">{card.value}</p>
                        {card.sub && <p className="mt-1 text-xs text-slate-400">{card.sub}</p>}
                    </div>
                ))}
            </div>

            <div className="mt-6 rounded-xl border border-slate-200 bg-white p-5">
                <h2 className="text-sm font-semibold text-slate-700">Tenants por plan</h2>
                <div className="mt-4 space-y-3">
                    {stats.plans.map((plan) => {
                        const count = stats.per_plan[plan.slug] ?? 0;
                        const total = stats.total_tenants || 1;
                        const width = Math.round((count / total) * 100);
                        return (
                            <div key={plan.id}>
                                <div className="flex items-center justify-between text-sm">
                                    <span className="text-slate-700">{plan.name}</span>
                                    <span className="text-slate-500">{count} tenants</span>
                                </div>
                                <div className="mt-1 h-2 rounded-full bg-slate-100">
                                    <div
                                        className="h-2 rounded-full bg-slate-900"
                                        style={{ width: `${width}%` }}
                                    />
                                </div>
                            </div>
                        );
                    })}
                </div>
            </div>

            <div className="mt-6 grid gap-6 lg:grid-cols-2">
                <PaymentTable
                    title="Pagos pendientes"
                    payments={stats.pending_payments}
                    total={stats.pending_payments_total}
                    emptyText="No hay pagos pendientes."
                    dateLabel="Vence"
                    paymentStatusStyles={paymentStatusStyles}
                    date={date}
                />
                <PaymentTable
                    title="Historial reciente"
                    payments={stats.payment_history}
                    total={null}
                    emptyText="No hay pagos registrados."
                    dateLabel="Pagado"
                    paymentStatusStyles={paymentStatusStyles}
                    date={date}
                />
            </div>
        </AuthenticatedLayout>
    );
}

function PaymentTable({ title, payments = [], total, emptyText, dateLabel, paymentStatusStyles, date }) {
    const money = new Intl.NumberFormat('es-MX', {
        style: 'currency',
        currency: 'MXN',
        maximumFractionDigits: 0,
    });

    return (
        <div className="overflow-hidden rounded-xl border border-slate-200 bg-white">
            <div className="flex items-center justify-between border-b border-slate-200 px-5 py-4">
                <h2 className="text-sm font-semibold text-slate-700">{title}</h2>
                {title === 'Pagos pendientes' && (
                    <span className="text-sm font-semibold text-amber-700">
                        {new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' }).format(Number(total ?? 0))}
                    </span>
                )}
            </div>
            {payments.length === 0 ? (
                <p className="px-5 py-8 text-center text-sm text-slate-400">{emptyText}</p>
            ) : (
                <div className="divide-y divide-slate-100">
                    {payments.map((payment) => (
                        <div key={payment.id} className="flex items-center justify-between gap-4 px-5 py-4">
                            <div className="min-w-0">
                                <p className="truncate text-sm font-medium text-slate-900">{payment.tenant_name ?? payment.tenant_id}</p>
                                <p className="mt-1 text-xs text-slate-500">
                                    {payment.uuid.slice(0, 8)} · {date(payment.billing_period_start)} - {date(payment.billing_period_end)}
                                </p>
                            </div>
                            <div className="shrink-0 text-right">
                                <p className="text-sm font-semibold text-slate-900">{money.format(payment.amount)}</p>
                                <p className="mt-1 text-xs text-slate-500">{dateLabel}: {date(payment.paid_at ?? payment.due_date)}</p>
                                <span className={`mt-1 inline-block rounded-full border px-2 py-0.5 text-[11px] ${paymentStatusStyles[payment.status] ?? ''}`}>
                                    {payment.status}
                                </span>
                                <Link href={`/tenants/${payment.tenant_id}`} className="ml-2 text-xs font-medium text-slate-600 hover:underline">
                                    Ver tenant
                                </Link>
                            </div>
                        </div>
                    ))}
                </div>
            )}
        </div>
    );
}