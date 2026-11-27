import { Link } from '@inertiajs/react';
import AuthenticatedLayout from '../../Layouts/AuthenticatedLayout';
import PlanForm from './PlanForm';

export default function PlansCreate() {
    return (
        <AuthenticatedLayout>
            <div className="flex items-center gap-3">
                <Link href="/plans" className="text-sm text-slate-500 hover:underline">← Planes</Link>
                <h1 className="text-2xl font-semibold text-slate-900">Nuevo plan</h1>
            </div>
            <PlanForm />
        </AuthenticatedLayout>
    );
}