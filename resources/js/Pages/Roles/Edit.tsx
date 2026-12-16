import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, useForm, Link } from '@inertiajs/react';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import TextInput from '@/Components/TextInput';
import InputLabel from '@/Components/InputLabel';
import InputError from '@/Components/InputError';
import Checkbox from '@/Components/Checkbox';
import { Shield, ArrowLeft, Save, RefreshCw } from 'lucide-react';
import { FormEventHandler } from 'react';
import { PERMISSIONS } from '@/constants/permissions';

interface Role {
    id: number;
    name: string;
    permissions: string[];
}

export default function Edit({ role }: { role: Role }) {
    const { data, setData, patch, processing, errors } = useForm({
        name: role.name,
        permissions: role.permissions || [],
    });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        patch(route('roles.update', role.id));
    };

    const togglePermission = (permissionId: string, checked: boolean) => {
        setData((prev) => {
            const current = new Set(prev.permissions || []);
            if (checked) {
                current.add(permissionId);
            } else {
                current.delete(permissionId);
            }
            return { ...prev, permissions: Array.from(current) };
        });
    };

    const categories = ['General', 'Patients', 'Tests', 'Diagnostic Centre', 'Financial', 'Administrative'];

    return (
        <AuthenticatedLayout
            header={
                <div className="flex items-center gap-4">
                    <Link href={route('roles.index')} className="text-gray-500 hover:text-gray-700 transition-colors">
                        <ArrowLeft className="w-5 h-5" />
                    </Link>
                    <h2 className="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight flex items-center">
                        <Shield className="w-5 h-5 mr-2 text-indigo-500" />
                        Edit Role: {role.name}
                    </h2>
                </div>
            }
        >
            <Head title={`Edit Role: ${role.name}`} />

            <div className="py-12">
                <div className="max-w-4xl mx-auto sm:px-6 lg:px-8">
                    <form onSubmit={submit} className="bg-white dark:bg-gray-800 shadow-sm sm:rounded-lg overflow-hidden">
                        <div className="p-6 space-y-6">
                            <div>
                                <InputLabel htmlFor="name" value="Role Name" />
                                <TextInput
                                    id="name"
                                    className="mt-1 block w-full"
                                    value={data.name}
                                    onChange={(e) => setData('name', e.target.value)}
                                    required
                                    isFocused
                                />
                                <InputError message={errors.name} className="mt-2" />
                            </div>

                            <div className="border-t dark:border-gray-700 pt-6">
                                <h3 className="text-sm font-bold text-gray-500 uppercase tracking-wider mb-4 flex items-center">
                                    <Shield className="w-4 h-4 mr-2" />
                                    Modify Permissions
                                </h3>
                                
                                <div className="space-y-6">
                                    {categories.map(category => (
                                        <div key={category} className="bg-gray-50 dark:bg-gray-900/50 rounded-xl p-4 border dark:border-gray-700">
                                            <h4 className="text-xs font-bold text-indigo-600 dark:text-indigo-400 uppercase tracking-widest mb-3 pb-2 border-b dark:border-gray-700">
                                                {category}
                                            </h4>
                                            <div className="grid grid-cols-1 md:grid-cols-2 gap-3">
                                                {PERMISSIONS.filter(p => p.category === category).map(permission => (
                                                    <label key={permission.id} className="flex items-center gap-3 cursor-pointer group">
                                                        <Checkbox
                                                            checked={(data.permissions || []).includes(permission.id)}
                                                            onChange={(e) => togglePermission(permission.id, e.target.checked)}
                                                        />
                                                        <span className="text-sm text-gray-700 dark:text-gray-300 group-hover:text-indigo-600 dark:group-hover:text-indigo-400 transition-colors">
                                                            {permission.label}
                                                        </span>
                                                    </label>
                                                ))}
                                            </div>
                                        </div>
                                    ))}
                                </div>
                            </div>
                        </div>

                        <div className="px-6 py-4 bg-gray-50 dark:bg-gray-900 border-t dark:border-gray-700 flex justify-end gap-3">
                            <Link href={route('roles.index')}>
                                <SecondaryButton>Cancel</SecondaryButton>
                            </Link>
                            <PrimaryButton disabled={processing} className="flex items-center gap-2">
                                <RefreshCw className={`w-4 h-4 ${processing ? 'animate-spin' : ''}`} />
                                Update Role
                            </PrimaryButton>
                        </div>
                    </form>
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
