import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, useForm, Link, router } from '@inertiajs/react';
import { PageProps } from '@/types';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import Checkbox from '@/Components/Checkbox';
import TextInput from '@/Components/TextInput';
import InputLabel from '@/Components/InputLabel';
import InputError from '@/Components/InputError';
import { Edit, Plus, Mail, Phone, Search, MapPin, Users, Calendar } from 'lucide-react';
import { FormEventHandler, useState } from 'react';
import Pagination from '@/Components/Pagination';

interface Lab {
    id: number;
    name: string;
    slug: string;
    email: string;
    phone: string;
    address: string;
    is_active: boolean;
    expires_at: string | null;
    users_count?: number;
}

interface PaginatedLabs {
    data: Lab[];
    links: any[];
    current_page: number;
    total: number;
}

export default function Index({ auth, labs, filters }: PageProps<{ labs: PaginatedLabs; filters: { search?: string; status?: string } }>) {
    const { data, setData, post, patch, processing, errors, reset } = useForm({
        id: null as number | null,
        name: '',
        email: '',
        phone: '',
        address: '',
        is_active: true,
        expires_at: '' as string | null,
    });

    const [isEditing, setIsEditing] = useState(false);
    const [showForm, setShowForm] = useState(false);

    const [searchTerm, setSearchTerm] = useState(filters?.search || '');
    const [statusFilter, setStatusFilter] = useState(filters?.status || 'all');

    const handleSearchSubmit = () => {
        router.get(route('super-admin.labs.index'), {
            search: searchTerm,
            status: statusFilter
        }, { preserveState: true });
    };

    const handleFilterChange = (key: string, value: string) => {
        const newFilters = {
            search: searchTerm,
            status: statusFilter,
            [key]: value
        };
        if (key === 'status') setStatusFilter(value);
        router.get(route('super-admin.labs.index'), newFilters, { preserveState: true });
    };

    const getSubscriptionStatus = (expiresAt: string | null, isActive: boolean) => {
        if (!isActive) return { label: 'Disabled', className: 'bg-red-100 text-red-800 dark:bg-red-950/30 dark:text-red-400 font-bold' };
        if (!expiresAt) return { label: 'No Expiry', className: 'bg-gray-100 text-gray-800 dark:bg-gray-700 dark:text-gray-300' };
        
        const expiry = new Date(expiresAt);
        const now = new Date();
        const diff = expiry.getTime() - now.getTime();
        const days = Math.ceil(diff / (1000 * 60 * 60 * 24));
        
        if (days < 0) {
            return { label: 'Expired', className: 'bg-red-100 text-red-800 dark:bg-red-950/30 dark:text-red-400 font-extrabold' };
        } else if (days === 0) {
            return { label: 'Expires Today', className: 'bg-amber-100 text-amber-800 dark:bg-amber-950/30 dark:text-amber-400 font-extrabold' };
        } else if (days <= 7) {
            return { label: `${days} days left`, className: 'bg-amber-100 text-amber-800 dark:bg-amber-950/30 dark:text-amber-400 font-bold animate-pulse' };
        } else {
            return { label: `${days} days left`, className: 'bg-green-100 text-green-800 dark:bg-green-950/30 dark:text-green-400 font-bold' };
        }
    };

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        if (isEditing && data.id) {
            patch(route('super-admin.labs.update', data.id), {
                onSuccess: () => {
                    setIsEditing(false);
                    setShowForm(false);
                    reset();
                }
            });
        } else {
            post(route('super-admin.labs.store'), {
                onSuccess: () => {
                    setShowForm(false);
                    reset();
                }
            });
        }
    };

    const handleEdit = (lab: Lab) => {
        setIsEditing(true);
        setShowForm(true);
        setData({
            id: lab.id,
            name: lab.name,
            email: lab.email || '',
            phone: lab.phone || '',
            address: lab.address || '',
            is_active: lab.is_active,
            expires_at: lab.expires_at ? lab.expires_at.split('T')[0] : '', // Extract date part for input
        });
    };

    return (
        <AuthenticatedLayout
            header={<h2 className="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">Laboratory Network</h2>}
        >
            <Head title="Manage Labs" />

            <div className="py-12">
                <div className="max-w-7xl mx-auto sm:px-6 lg:px-8">
                    <div className="flex justify-between items-center mb-6">
                        <h3 className="text-lg font-medium text-gray-900 dark:text-gray-100">Laboratories</h3>
                        <Link
                            href={route('super-admin.labs.create')}
                            className="inline-flex items-center px-4 py-2 bg-gray-800 dark:bg-gray-200 border border-transparent rounded-md font-semibold text-xs text-white dark:text-gray-800 uppercase tracking-widest hover:bg-gray-700 dark:hover:bg-white focus:bg-gray-700 dark:focus:bg-white active:bg-gray-900 dark:active:bg-gray-300 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 dark:focus:ring-offset-gray-800 transition ease-in-out duration-150"
                        >
                            <Plus className="w-4 h-4 mr-2" />
                            Register New Lab
                        </Link>
                    </div>

                    {showForm && (
                        <div className="bg-white dark:bg-gray-800 overflow-hidden shadow-sm sm:rounded-lg p-6 mb-6">
                            <h4 className="text-md font-medium mb-4">{isEditing ? 'Update Lab Details' : 'Register New Lab'}</h4>
                            <form onSubmit={submit} className="grid grid-cols-1 md:grid-cols-2 gap-4">
                                <div>
                                    <InputLabel htmlFor="name" value="Lab Name" />
                                    <TextInput id="name" className="mt-1 block w-full" value={data.name} onChange={(e) => setData('name', e.target.value)} required />
                                    <InputError message={errors.name} className="mt-2" />
                                </div>
                                <div>
                                    <InputLabel htmlFor="email" value="Official Email" />
                                    <TextInput id="email" type="email" className="mt-1 block w-full" value={data.email} onChange={(e) => setData('email', e.target.value)} />
                                    <InputError message={errors.email} className="mt-2" />
                                </div>
                                <div>
                                    <InputLabel htmlFor="phone" value="Phone Number" />
                                    <TextInput id="phone" type="text" className="mt-1 block w-full" value={data.phone} onChange={(e) => setData('phone', e.target.value)} />
                                    <InputError message={errors.phone} className="mt-2" />
                                </div>
                                <div>
                                    <InputLabel htmlFor="expires_at" value="Subscription Expiry" />
                                    <TextInput id="expires_at" type="date" className="mt-1 block w-full" value={data.expires_at || ''} onChange={(e) => setData('expires_at', e.target.value)} />
                                    <InputError message={errors.expires_at} className="mt-2" />
                                </div>
                                <div className="md:col-span-2">
                                    <InputLabel htmlFor="address" value="Physical Address" />
                                    <TextInput id="address" type="text" className="mt-1 block w-full" value={data.address} onChange={(e) => setData('address', e.target.value)} />
                                    <InputError message={errors.address} className="mt-2" />
                                </div>
                                <div className="md:col-span-2">
                                    <label className="flex items-center">
                                        <Checkbox
                                            name="is_active"
                                            checked={data.is_active}
                                            onChange={(e) => setData('is_active', e.target.checked)}
                                        />
                                        <span className="ms-2 text-sm text-gray-600 dark:text-gray-400">Account Active</span>
                                    </label>
                                </div>
                                <div className="md:col-span-2 flex justify-end gap-2">
                                    <SecondaryButton onClick={() => {
                                        setShowForm(false);
                                        setIsEditing(false);
                                        reset();
                                    }}>Cancel</SecondaryButton>
                                    <PrimaryButton disabled={processing}>{isEditing ? 'Update Lab Details' : 'Register'}</PrimaryButton>
                                </div>
                            </form>
                        </div>
                    )}

                    {/* Filters & Search */}
                    <div className="bg-white dark:bg-gray-800 p-6 rounded-xl shadow-sm border dark:border-gray-700 flex flex-col md:flex-row gap-4 items-center justify-between mb-6">
                        <div className="flex-1 w-full">
                            <label className="block text-xs font-bold text-gray-500 uppercase tracking-widest mb-1">Search Labs</label>
                            <div className="relative">
                                <input
                                    type="text"
                                    className="w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 rounded-md text-sm pl-3 pr-10 py-2"
                                    placeholder="Search by name, email, phone, or address..."
                                    value={searchTerm}
                                    onChange={(e) => setSearchTerm(e.target.value)}
                                    onKeyDown={(e) => {
                                        if (e.key === 'Enter') handleSearchSubmit();
                                    }}
                                />
                                <button
                                    onClick={handleSearchSubmit}
                                    className="absolute right-2 top-1/2 -translate-y-1/2 p-1 text-gray-400 hover:text-gray-600 dark:hover:text-gray-200"
                                >
                                    <Search className="w-4 h-4" />
                                </button>
                            </div>
                        </div>

                        <div className="w-full md:w-48">
                            <label className="block text-xs font-bold text-gray-500 uppercase tracking-widest mb-1">Status</label>
                            <select
                                className="w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 rounded-md text-sm"
                                value={statusFilter}
                                onChange={(e) => handleFilterChange('status', e.target.value)}
                            >
                                <option value="all">All Statuses</option>
                                <option value="active">Active</option>
                                <option value="disabled">Disabled</option>
                            </select>
                        </div>
                    </div>

                    <div className="bg-white dark:bg-gray-800 overflow-hidden shadow-sm sm:rounded-lg">
                        <div className="overflow-x-auto">
                            <table className="min-w-full divide-y divide-gray-200 dark:divide-gray-700">
                                <thead className="bg-gray-50 dark:bg-gray-900">
                                    <tr>
                                        <th className="px-6 py-3 text-left text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wider">Lab Details</th>
                                        <th className="px-6 py-3 text-left text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wider">Contact Info</th>
                                        <th className="px-6 py-3 text-left text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wider">Staff Count</th>
                                        <th className="px-6 py-3 text-left text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wider">Subscription & Status</th>
                                        <th className="px-6 py-3 text-left text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wider">Actions</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-gray-200 dark:divide-gray-700">
                                    {labs.data.map((lab) => {
                                        const subStatus = getSubscriptionStatus(lab.expires_at, lab.is_active);
                                        return (
                                            <tr key={lab.id} className="hover:bg-gray-50 dark:hover:bg-gray-700/50 transition-colors">
                                                <td className="px-6 py-4">
                                                    <div className="text-sm font-bold text-gray-900 dark:text-gray-100">{lab.name}</div>
                                                    <div className="text-xs text-gray-500 font-mono mt-0.5">{lab.slug}</div>
                                                    {lab.address && (
                                                        <div className="text-[10px] text-gray-400 dark:text-gray-500 flex items-center gap-1 mt-1">
                                                            <MapPin className="w-3 h-3 flex-shrink-0" />
                                                            <span className="truncate max-w-[200px]">{lab.address}</span>
                                                        </div>
                                                    )}
                                                </td>
                                                <td className="px-6 py-4 text-sm">
                                                    {lab.email && (
                                                        <div className="flex items-center gap-1 text-gray-600 dark:text-gray-300">
                                                            <Mail className="w-3.5 h-3.5" /> {lab.email}
                                                        </div>
                                                    )}
                                                    {lab.phone && (
                                                        <div className="flex items-center gap-1 text-gray-500 dark:text-gray-400 mt-1">
                                                            <Phone className="w-3 h-3" /> {lab.phone}
                                                        </div>
                                                    )}
                                                </td>
                                                <td className="px-6 py-4 text-sm">
                                                    <div className="flex items-center gap-1.5 font-semibold text-gray-700 dark:text-gray-300">
                                                        <Users className="w-4 h-4 text-indigo-400" />
                                                        {lab.users_count ?? 0}
                                                    </div>
                                                </td>
                                                <td className="px-6 py-4">
                                                    <div className="space-y-1.5">
                                                        <span className={`px-2.5 py-0.5 text-xs rounded-full ${subStatus.className}`}>
                                                            {subStatus.label}
                                                        </span>
                                                        {lab.expires_at && (
                                                            <div className="text-[10px] text-gray-400 flex items-center gap-1">
                                                                <Calendar className="w-3 h-3" />
                                                                Expires: {new Date(lab.expires_at).toLocaleDateString()}
                                                            </div>
                                                        )}
                                                    </div>
                                                </td>
                                                <td className="px-6 py-4 text-sm">
                                                    <button onClick={() => handleEdit(lab)} className="p-2 bg-gray-100 dark:bg-gray-800 text-gray-600 dark:text-gray-300 hover:text-indigo-600 dark:hover:text-indigo-400 rounded-lg transition-colors">
                                                        <Edit className="w-4 h-4" />
                                                    </button>
                                                </td>
                                            </tr>
                                        );
                                    })}
                                    {labs.data.length === 0 && (
                                        <tr>
                                            <td colSpan={5} className="px-6 py-12 text-center text-gray-500 dark:text-gray-400 italic">
                                                No laboratories registered.
                                            </td>
                                        </tr>
                                    )}
                                </tbody>
                            </table>
                        </div>
                        <div className="px-6 py-4 border-t border-gray-200 dark:border-gray-700 flex flex-col md:flex-row justify-between items-center gap-4 bg-gray-50/50 dark:bg-gray-900/10">
                            <div className="text-sm text-gray-500">
                                Showing {labs.data.length} of {labs.total} labs
                            </div>
                            <Pagination links={labs.links} />
                        </div>
                    </div>
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
