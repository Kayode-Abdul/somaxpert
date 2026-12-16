import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, useForm, router } from '@inertiajs/react';
import { PageProps } from '@/types';
import InputLabel from '@/Components/InputLabel';
import TextInput from '@/Components/TextInput';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import { FormEventHandler, useState } from 'react';

interface Resource {
    id: number;
    name: string;
    resource_type: string;
    modality: string | null;
    location: string | null;
    is_active: boolean;
    notes: string | null;
}

export default function Index({ resources }: PageProps<{ resources: Resource[] }>) {
    const [editing, setEditing] = useState<Resource | null>(null);
    const { data, setData, post, put, processing, reset } = useForm({
        name: '',
        resource_type: 'room',
        modality: '',
        location: '',
        is_active: true,
        notes: '',
    });

    const startEdit = (r: Resource) => {
        setEditing(r);
        setData({
            name: r.name,
            resource_type: r.resource_type,
            modality: r.modality || '',
            location: r.location || '',
            is_active: r.is_active,
            notes: r.notes || '',
        });
    };

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        if (editing) {
            put(route('diagnostic-resources.update', editing.id), {
                onSuccess: () => {
                    setEditing(null);
                    reset();
                },
            });
        } else {
            post(route('diagnostic-resources.store'), {
                onSuccess: () => reset(),
            });
        }
    };

    return (
        <AuthenticatedLayout header={<h2 className="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">Rooms / Machines</h2>}>
            <Head title="Diagnostic Resources" />
            <div className="py-6">
                <div className="max-w-5xl mx-auto sm:px-6 lg:px-8 space-y-6">
                    <form onSubmit={submit} className="bg-white dark:bg-gray-800 shadow-sm sm:rounded-lg p-6 grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <InputLabel value="Name" />
                            <TextInput className="mt-1 w-full" value={data.name} onChange={(e) => setData('name', e.target.value)} required />
                        </div>
                        <div>
                            <InputLabel value="Type" />
                            <select className="mt-1 w-full rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-900" value={data.resource_type} onChange={(e) => setData('resource_type', e.target.value)}>
                                <option value="room">Room</option>
                                <option value="machine">Machine</option>
                                <option value="device">Device</option>
                            </select>
                        </div>
                        <div>
                            <InputLabel value="Modality" />
                            <TextInput className="mt-1 w-full" placeholder="XR / US / CT / MRI / ECG" value={data.modality} onChange={(e) => setData('modality', e.target.value)} />
                        </div>
                        <div>
                            <InputLabel value="Location" />
                            <TextInput className="mt-1 w-full" value={data.location} onChange={(e) => setData('location', e.target.value)} />
                        </div>
                        <div className="md:col-span-2 flex items-center gap-3">
                            <label className="inline-flex items-center gap-2 text-sm">
                                <input type="checkbox" checked={data.is_active} onChange={(e) => setData('is_active', e.target.checked)} />
                                Active
                            </label>
                            <PrimaryButton disabled={processing}>{editing ? 'Update' : 'Add resource'}</PrimaryButton>
                            {editing && (
                                <SecondaryButton type="button" onClick={() => { setEditing(null); reset(); }}>
                                    Cancel
                                </SecondaryButton>
                            )}
                        </div>
                    </form>

                    <div className="bg-white dark:bg-gray-800 shadow-sm sm:rounded-lg overflow-hidden">
                        <table className="min-w-full text-sm divide-y divide-gray-200 dark:divide-gray-700">
                            <thead className="bg-gray-50 dark:bg-gray-900/40">
                                <tr>
                                    <th className="px-4 py-3 text-left">Name</th>
                                    <th className="px-4 py-3 text-left">Type</th>
                                    <th className="px-4 py-3 text-left">Modality</th>
                                    <th className="px-4 py-3 text-left">Location</th>
                                    <th className="px-4 py-3 text-left">Status</th>
                                    <th className="px-4 py-3"></th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-gray-100 dark:divide-gray-700">
                                {resources.map((r) => (
                                    <tr key={r.id}>
                                        <td className="px-4 py-3 font-medium">{r.name}</td>
                                        <td className="px-4 py-3 capitalize">{r.resource_type}</td>
                                        <td className="px-4 py-3">{r.modality || '—'}</td>
                                        <td className="px-4 py-3">{r.location || '—'}</td>
                                        <td className="px-4 py-3">{r.is_active ? 'Active' : 'Inactive'}</td>
                                        <td className="px-4 py-3 text-right space-x-2">
                                            <button type="button" className="text-indigo-600" onClick={() => startEdit(r)}>Edit</button>
                                            <button
                                                type="button"
                                                className="text-red-600"
                                                onClick={() => {
                                                    if (confirm('Remove this resource?')) {
                                                        router.delete(route('diagnostic-resources.destroy', r.id));
                                                    }
                                                }}
                                            >
                                                Delete
                                            </button>
                                        </td>
                                    </tr>
                                ))}
                                {resources.length === 0 && (
                                    <tr>
                                        <td colSpan={6} className="px-4 py-8 text-center text-gray-500 italic">
                                            No rooms/machines yet. Add X-ray room, ultrasound suite, ECG device, etc.
                                        </td>
                                    </tr>
                                )}
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
