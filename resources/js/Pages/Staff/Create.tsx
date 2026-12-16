import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, useForm, Link } from '@inertiajs/react';
import { FormEventHandler } from 'react';
import InputError from '@/Components/InputError';
import InputLabel from '@/Components/InputLabel';
import PrimaryButton from '@/Components/PrimaryButton';
import TextInput from '@/Components/TextInput';
import { UserPlus, ArrowLeft, Mail, Tag, Shield, Eye, EyeOff } from 'lucide-react';
import Checkbox from '@/Components/Checkbox';
import { useState } from 'react';
import { PageProps } from '@/types';
import { PERMISSIONS } from '@/constants/permissions';
import { isLabAdminRole, permissionsForRole } from '@/Utils/staffPermissions';

interface Role {
    id: number;
    name: string;
    permissions: string[];
}

export default function Create({ roles }: PageProps<{ roles: Role[] }>) {
    // Prefer a non-admin role so granular checkboxes are editable by default.
    const initialRoleRecord =
        roles.find((role) => !isLabAdminRole(role.name)) || roles[0] || null;
    const initialRole = initialRoleRecord?.name || '';

    const { data, setData, post, processing, errors, reset, transform } = useForm({
        first_name: '',
        last_name: '',
        email: '',
        password: '',
        password_confirmation: '',
        role: initialRole,
        department: '',
        permissions: permissionsForRole(initialRole, initialRoleRecord?.permissions || []),
    });

    const [showPassword, setShowPassword] = useState(false);
    const [showConfirmPassword, setShowConfirmPassword] = useState(false);
    const labAdminLocked = isLabAdminRole(data.role);

    const togglePermission = (id: string, checked: boolean) => {
        if (labAdminLocked) return;
        setData((prev) => {
            const current = new Set(prev.permissions || []);
            if (checked) {
                current.add(id);
            } else {
                current.delete(id);
            }
            return { ...prev, permissions: Array.from(current) };
        });
    };

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        const permissions = data.permissions || [];
        transform((form) => ({
            ...form,
            permissions,
            permissions_json: JSON.stringify(permissions),
        }));
        post(route('staff.store'), {
            onFinish: () => transform((form) => form),
        });
    };

    return (
        <AuthenticatedLayout
            header={<h2 className="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight flex items-center gap-2">
                <UserPlus className="w-5 h-5 text-indigo-500" />
                Add New Staff Member
            </h2>}
        >
            <Head title="Add Staff" />

            <div className="py-12">
                <div className="max-w-4xl mx-auto sm:px-6 lg:px-8">
                    <div className="bg-white dark:bg-gray-800 overflow-hidden shadow-sm sm:rounded-lg p-6">
                        <div className="mb-6">
                            <Link
                                href={route('staff.index')}
                                className="inline-flex items-center text-sm text-gray-600 dark:text-gray-400 hover:text-indigo-500"
                            >
                                <ArrowLeft className="w-4 h-4 mr-1" />
                                Back to Staff List
                            </Link>
                        </div>

                        <form onSubmit={submit} className="space-y-6">
                            <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
                                <div>
                                    <InputLabel htmlFor="first_name" value="First Name *" />
                                    <TextInput
                                        id="first_name"
                                        value={data.first_name}
                                        onChange={(e) => setData('first_name', e.target.value)}
                                        className="mt-1 block w-full"
                                        required
                                        isFocused
                                    />
                                    <InputError message={errors.first_name} className="mt-2" />
                                </div>

                                <div>
                                    <InputLabel htmlFor="last_name" value="Last Name" />
                                    <TextInput
                                        id="last_name"
                                        name="last_name"
                                        value={data.last_name}
                                        className="mt-1 block w-full"
                                        autoComplete="family-name"
                                        onChange={(e) => setData('last_name', e.target.value)}
                                    />
                                    <InputError message={errors.last_name} className="mt-2" />
                                </div>
                            </div>

                            <div>
                                <InputLabel htmlFor="email" value="Email Address" />
                                <div className="relative mt-1">
                                    <div className="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                                        <Mail className="h-4 w-4 text-gray-400" />
                                    </div>
                                    <TextInput
                                        id="email"
                                        type="email"
                                        value={data.email}
                                        onChange={(e) => setData('email', e.target.value)}
                                        className="block w-full pl-10"
                                        required
                                    />
                                </div>
                                <InputError message={errors.email} className="mt-2" />
                            </div>

                            <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
                                <div>
                                    <InputLabel htmlFor="role" value="Designated Role" />
                                    <select
                                        id="role"
                                        value={data.role}
                                        onChange={(e) => {
                                            const selectedRole = roles.find(r => r.name === e.target.value);
                                            setData((prev) => ({
                                                ...prev,
                                                role: e.target.value,
                                                permissions: permissionsForRole(
                                                    e.target.value,
                                                    selectedRole?.permissions || [],
                                                ),
                                            }));
                                        }}
                                        className="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-indigo-500 dark:focus:border-indigo-600 focus:ring-indigo-500 dark:focus:ring-indigo-600 rounded-md shadow-sm"
                                        required
                                    >
                                        <option value="" disabled>Select a role...</option>
                                        {roles.map(role => (
                                            <option key={role.id} value={role.name}>{role.name}</option>
                                        ))}
                                    </select>
                                    <InputError message={errors.role} className="mt-2" />
                                </div>

                                <div>
                                    <InputLabel htmlFor="department" value="Department (Optional)" />
                                    <div className="relative mt-1">
                                        <div className="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                                            <Tag className="h-4 w-4 text-gray-400" />
                                        </div>
                                        <TextInput
                                            id="department"
                                            value={data.department}
                                            onChange={(e) => setData('department', e.target.value)}
                                            className="block w-full pl-10"
                                        />
                                    </div>
                                    <InputError message={errors.department} className="mt-2" />
                                </div>
                            </div>

                            <div className="grid grid-cols-1 md:grid-cols-2 gap-6 pt-4 border-t dark:border-gray-700">
                                <div>
                                    <InputLabel htmlFor="password" value="Initial Password" />
                                    <div className="relative">
                                        <TextInput
                                            id="password"
                                            type={showPassword ? "text" : "password"}
                                            value={data.password}
                                            onChange={(e) => setData('password', e.target.value)}
                                            className="mt-1 block w-full pr-10"
                                            required
                                        />
                                        <button
                                            type="button"
                                            className="absolute inset-y-0 right-0 pr-3 flex items-center text-gray-500 hover:text-gray-700"
                                            onClick={() => setShowPassword(!showPassword)}
                                        >
                                            {showPassword ? <EyeOff className="h-5 w-5" /> : <Eye className="h-5 w-5" />}
                                        </button>
                                    </div>
                                    <InputError message={errors.password} className="mt-2" />
                                </div>

                                <div>
                                    <InputLabel htmlFor="password_confirmation" value="Confirm Password" />
                                    <div className="relative">
                                        <TextInput
                                            id="password_confirmation"
                                            type={showConfirmPassword ? "text" : "password"}
                                            value={data.password_confirmation}
                                            onChange={(e) => setData('password_confirmation', e.target.value)}
                                            className="mt-1 block w-full pr-10"
                                            required
                                        />
                                        <button
                                            type="button"
                                            className="absolute inset-y-0 right-0 pr-3 flex items-center text-gray-500 hover:text-gray-700"
                                            onClick={() => setShowConfirmPassword(!showConfirmPassword)}
                                        >
                                            {showConfirmPassword ? <EyeOff className="h-5 w-5" /> : <Eye className="h-5 w-5" />}
                                        </button>
                                    </div>
                                    <InputError message={errors.password_confirmation} className="mt-2" />
                                </div>
                            </div>

                            <div className="pt-6 border-t dark:border-gray-700">
                                <h4 className="text-sm font-bold text-gray-500 uppercase flex items-center mb-4">
                                    <Shield className="h-4 w-4 mr-2" /> Granular Permissions
                                </h4>
                                {labAdminLocked && (
                                    <p className="mb-4 text-sm text-indigo-700 dark:text-indigo-300 bg-indigo-50 dark:bg-indigo-900/20 border border-indigo-100 dark:border-indigo-900/40 rounded-md px-3 py-2">
                                        Lab admin roles automatically receive every permission.
                                    </p>
                                )}
                                <div className="grid grid-cols-1 md:grid-cols-3 gap-6">
                                    {['General', 'Patients', 'Tests', 'Diagnostic Centre', 'Financial', 'Administrative'].map(category => (
                                        <div key={category} className="space-y-2">
                                            <h5 className="text-xs font-bold text-gray-400 uppercase border-b pb-1 mb-2">{category}</h5>
                                            {PERMISSIONS.filter(p => p.category === category).map(permission => (
                                                <label key={permission.id} className={`flex items-center gap-2 p-1 rounded transition-colors ${labAdminLocked ? 'opacity-80 cursor-not-allowed' : 'cursor-pointer hover:bg-gray-50 dark:hover:bg-gray-700/50'}`}>
                                                    <Checkbox
                                                        checked={(data.permissions || []).includes(permission.id)}
                                                        onChange={(e) => togglePermission(permission.id, e.target.checked)}
                                                        disabled={labAdminLocked}
                                                    />
                                                    <span className="text-sm text-gray-700 dark:text-gray-300">{permission.label}</span>
                                                </label>
                                            ))}
                                        </div>
                                    ))}
                                </div>
                            </div>

                            <div className="flex items-center justify-end">
                                <PrimaryButton className="ml-4" disabled={processing}>
                                    Register Staff Member
                                </PrimaryButton>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
