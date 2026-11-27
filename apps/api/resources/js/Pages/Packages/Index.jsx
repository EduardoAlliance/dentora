import { Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import AuthenticatedLayout from '../../Layouts/AuthenticatedLayout';

const colorStyles = {
    primary: 'bg-slate-100 text-slate-700 border-slate-200',
    secondary: 'bg-slate-100 text-slate-700 border-slate-200',
    success: 'bg-emerald-100 text-emerald-700 border-emerald-200',
    warning: 'bg-amber-100 text-amber-700 border-amber-200',
    danger: 'bg-red-100 text-red-700 border-red-200',
    info: 'bg-blue-100 text-blue-700 border-blue-200',
};

function formatPrice(value) {
    return new Intl.NumberFormat('es-MX', {
        style: 'currency',
        currency: 'MXN',
    }).format(Number(value ?? 0));
}

export default function PackagesIndex({ packages }) {
    const { errors } = usePage().props;
    const [showCreate, setShowCreate] = useState(false);
    const [editingPackage, setEditingPackage] = useState(null);
    const [formData, setFormData] = useState({
        slug: '',
        name: '',
        price: '',
        max_clinics: 1,
        max_users: 50,
        features: '',
        color: 'primary',
        sort_order: 0,
        is_active: true,
    });

    function openCreate() {
        setFormData({
            slug: '',
            name: '',
            price: '',
            max_clinics: 1,
            max_users: 50,
            features: '',
            color: 'primary',
            sort_order: 0,
            is_active: true,
        });
        setShowCreate(true);
    }

    function openEdit(pkg) {
        setFormData({
            slug: pkg.slug,
            name: pkg.name,
            price: pkg.price,
            max_clinics: pkg.max_clinics,
            max_users: pkg.max_users,
            features: pkg.features?.join(', ') ?? '',
            color: pkg.color,
            sort_order: pkg.sort_order,
            is_active: pkg.is_active,
        });
        setEditingPackage(pkg);
        setShowCreate(true);
    }

    function closeModal() {
        setShowCreate(false);
        setEditingPackage(null);
    }

    function handleChange(e) {
        const { name, value, type } = e.target;
        setFormData((prev) => ({
            ...prev,
            [name]: type === 'checkbox' ? e.target.checked : value,
        }));
    }

    function handleSubmit(e) {
        e.preventDefault();
        const data = {
            ...formData,
            price: parseFloat(formData.price),
            max_clinics: parseInt(formData.max_clinics),
            max_users: parseInt(formData.max_users),
            sort_order: parseInt(formData.sort_order),
            features: formData.features.split(',').map(f => f.trim()).filter(Boolean),
        };

        if (editingPackage) {
            router.put(`/packages/${editingPackage.id}`, data, {
                onSuccess: closeModal,
            });
        } else {
            router.post('/packages', data, {
                onSuccess: closeModal,
            });
        }
    }

    function confirmDelete(pkg) {
        if (confirm(`¿Eliminar el plan "${pkg.name}"? No se puede si hay clínicas asignadas.`)) {
            router.delete(`/packages/${pkg.id}`);
        }
    }

    return (
        <AuthenticatedLayout>
            <div className="flex items-center justify-between">
                <div>
                    <h1 className="text-2xl font-semibold text-slate-900">Planes SaaS (Facturación)</h1>
                    <p className="mt-1 text-sm text-slate-500">Planes de suscripción mensual para clínicas.</p>
                </div>
                <button
                    type="button"
                    onClick={openCreate}
                    className="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                >
                    + Nuevo plan
                </button>
            </div>

            <div className="mt-6 overflow-hidden rounded-xl border border-slate-200 bg-white">
                <table className="w-full text-left text-sm">
                    <thead className="border-b border-slate-200 bg-slate-50 text-xs uppercase tracking-wide text-slate-500">
                        <tr>
                            <th className="px-4 py-3">Plan</th>
                            <th className="px-4 py-3">Precio</th>
                            <th className="px-4 py-3">Límites</th>
                            <th className="px-4 py-3">Características</th>
                            <th className="px-4 py-3">Estado</th>
                            <th className="px-4 py-3 text-right">Acciones</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-slate-100">
                        {packages.map((pkg) => (
                            <tr key={pkg.id} className="hover:bg-slate-50">
                                <td className="px-4 py-3">
                                    <p className="font-medium text-slate-900">{pkg.name}</p>
                                    <p className="text-xs text-slate-400 font-mono">{pkg.slug}</p>
                                </td>
                                <td className="px-4 py-3 font-medium">{formatPrice(pkg.price)}</td>
                                <td className="px-4 py-3 text-slate-600">
                                    <span className="rounded-full bg-slate-100 px-2 py-0.5 text-xs text-slate-600">
                                        {pkg.max_clinics} clínica(s)
                                    </span>
                                    <span className="rounded-full bg-slate-100 px-2 py-0.5 text-xs text-slate-600 ml-1">
                                        {pkg.max_users} usuarios
                                    </span>
                                </td>
                                <td className="px-4 py-3">
                                    <div className="flex flex-wrap gap-1">
                                        {pkg.features?.slice(0, 3).map((feat, i) => (
                                            <span key={i} className="rounded-full bg-blue-50 px-2 py-0.5 text-xs text-blue-700">
                                                {feat}
                                            </span>
                                        ))}
                                        {pkg.features?.length > 3 && (
                                            <span className="rounded-full bg-slate-100 px-2 py-0.5 text-xs text-slate-500">
                                                +{pkg.features.length - 3} más
                                            </span>
                                        )}
                                    </div>
                                </td>
                                <td className="px-4 py-3">
                                    <span className={`rounded-full border px-2.5 py-0.5 text-xs ${pkg.is_active ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-slate-50 text-slate-700 border-slate-200'}`}>
                                        {pkg.is_active ? 'Activo' : 'Inactivo'}
                                    </span>
                                </td>
                                <td className="px-4 py-3">
                                    <div className="flex items-center justify-end gap-2">
                                        <button
                                            type="button"
                                            onClick={() => openEdit(pkg)}
                                            className="text-xs font-medium text-slate-600 hover:underline"
                                        >
                                            Editar
                                        </button>
                                        <button
                                            type="button"
                                            onClick={() => confirmDelete(pkg)}
                                            className="text-xs font-medium text-red-600 hover:underline"
                                        >
                                            Eliminar
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        ))}
                        {packages.length === 0 && (
                            <tr>
                                <td colSpan={6} className="px-4 py-10 text-center text-slate-400">
                                    No hay planes creados.
                                </td>
                            </tr>
                        )}
                    </tbody>
                </table>
            </div>

            {/* Create/Edit Modal */}
            {showCreate && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
                    <div className="w-full max-w-2xl rounded-xl bg-white p-6 shadow-xl max-h-[90vh] overflow-y-auto">
                        <h3 className="text-lg font-semibold text-slate-900">
                            {editingPackage ? 'Editar plan' : 'Crear plan'}
                        </h3>
                        <form onSubmit={handleSubmit} className="mt-4 grid gap-4">
                            <div className="grid gap-1.5 md:grid-cols-2">
                                <div>
                                    <label className="block text-sm font-medium text-slate-700">Slug (único)</label>
                                    <input
                                        type="text"
                                        name="slug"
                                        value={formData.slug}
                                        onChange={handleChange}
                                        className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                        disabled={editingPackage}
                                        required
                                    />
                                    <p className="mt-1 text-xs text-slate-500">Identificador único (ej: basic, premium, enterprise)</p>
                                </div>
                                <div>
                                    <label className="block text-sm font-medium text-slate-700">Nombre</label>
                                    <input
                                        type="text"
                                        name="name"
                                        value={formData.name}
                                        onChange={handleChange}
                                        className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                        required
                                    />
                                </div>
                                <div>
                                    <label className="block text-sm font-medium text-slate-700">Precio mensual (MXN)</label>
                                    <input
                                        type="number"
                                        name="price"
                                        step="0.01"
                                        min="0"
                                        value={formData.price}
                                        onChange={handleChange}
                                        className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                        required
                                    />
                                </div>
                                <div>
                                    <label className="block text-sm font-medium text-slate-700">Máx. clínicas</label>
                                    <input
                                        type="number"
                                        name="max_clinics"
                                        min="1"
                                        value={formData.max_clinics}
                                        onChange={handleChange}
                                        className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                        required
                                    />
                                </div>
                                <div>
                                    <label className="block text-sm font-medium text-slate-700">Máx. usuarios</label>
                                    <input
                                        type="number"
                                        name="max_users"
                                        min="1"
                                        value={formData.max_users}
                                        onChange={handleChange}
                                        className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                        required
                                    />
                                </div>
                                <div>
                                    <label className="block text-sm font-medium text-slate-700">Color UI</label>
                                    <select
                                        name="color"
                                        value={formData.color}
                                        onChange={handleChange}
                                        className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                    >
                                        <option value="primary">Primario (Azul/Slate)</option>
                                        <option value="success">Éxito (Verde)</option>
                                        <option value="warning">Advertencia (Amarillo)</option>
                                        <option value="danger">Peligro (Rojo)</option>
                                        <option value="info">Info (Azul)</option>
                                        <option value="secondary">Secundario</option>
                                    </select>
                                </div>
                                <div>
                                    <label className="block text-sm font-medium text-slate-700">Orden</label>
                                    <input
                                        type="number"
                                        name="sort_order"
                                        min="0"
                                        value={formData.sort_order}
                                        onChange={handleChange}
                                        className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                    />
                                </div>
                                <div className="flex items-center gap-2">
                                    <input
                                        type="checkbox"
                                        name="is_active"
                                        checked={formData.is_active}
                                        onChange={handleChange}
                                        className="size-4 accent-primary"
                                    />
                                    <label className="text-sm text-slate-600">Activo</label>
                                </div>
                            </div>
                            <div>
                                <label className="block text-sm font-medium text-slate-700">Características (separadas por coma)</label>
                                <textarea
                                    name="features"
                                    value={formData.features}
                                    onChange={handleChange}
                                    rows={3}
                                    className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                    placeholder="Gestión de Citas, Historial Clínico, Recetas Digitales..."
                                />
                            </div>
                            <div className="flex justify-end gap-3 pt-4 border-t border-slate-100">
                                <button
                                    type="button"
                                    onClick={closeModal}
                                    className="rounded-lg border border-slate-300 px-4 py-2 text-sm text-slate-600 hover:bg-slate-50"
                                >
                                    Cancelar
                                </button>
                                <button
                                    type="submit"
                                    className="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                                >
                                    {editingPackage ? 'Actualizar' : 'Crear'}
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            )}

            {errors && Object.keys(errors).length > 0 && (
                <pre className="mt-4 rounded bg-red-50 p-3 text-xs text-red-600">{JSON.stringify(errors, null, 2)}</pre>
            )}
        </AuthenticatedLayout>
    );
}