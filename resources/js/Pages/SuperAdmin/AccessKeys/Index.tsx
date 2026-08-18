import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, useForm, router } from '@inertiajs/react';
import { PageProps } from '@/types';
import PrimaryButton from '@/Components/PrimaryButton';
import TextInput from '@/Components/TextInput';
import InputLabel from '@/Components/InputLabel';
import InputError from '@/Components/InputError';
import Modal from '@/Components/Modal';
import SecondaryButton from '@/Components/SecondaryButton';
import { Key, Copy, Check, Clock, ShieldCheck, Edit3, Trash2, Tag, Percent, AlertCircle, Search } from 'lucide-react';
import { FormEventHandler, useState } from 'react';
import Pagination from '@/Components/Pagination';

interface AccessKey {
    id: number;
    key: string;
    duration_days: number;
    is_activated: boolean;
    activated_at: string | null;
    expires_at: string | null;
    is_for_sale: boolean;
    price: string;
    plan_name: string | null;
    lab?: { name: string };
    creator?: { first_name: string; last_name: string };
}

interface PaginatedKeys {
    data: AccessKey[];
    links: any[];
    total: number;
}

export default function Index({ auth, keys, filters }: PageProps<{
    keys: PaginatedKeys;
    filters: { search?: string; status?: string; is_for_sale?: string };
}>) {
    const { data, setData, post, processing, errors, reset } = useForm({
        duration_days: 30,
        count: 1,
        is_for_sale: false,
        price: '0.00',
        plan_name: '',
    });

    const editForm = useForm({
        duration_days: 30,
        is_for_sale: false,
        price: '0.00',
        plan_name: '',
    });

    const [copiedKey, setCopiedKey] = useState<string | null>(null);
    const [editingKey, setEditingKey] = useState<AccessKey | null>(null);
    const [isEditOpen, setIsEditOpen] = useState(false);

    const [searchTerm, setSearchTerm] = useState(filters?.search || '');
    const [statusFilter, setStatusFilter] = useState(filters?.status || 'all');
    const [isForSaleFilter, setIsForSaleFilter] = useState(filters?.is_for_sale || 'all');

    const handleSearchSubmit = () => {
        router.get(route('super-admin.access-keys.index'), {
            search: searchTerm,
            status: statusFilter,
            is_for_sale: isForSaleFilter
        }, { preserveState: true });
    };

    const handleFilterChange = (key: string, value: string) => {
        const newFilters = {
            search: searchTerm,
            status: statusFilter,
            is_for_sale: isForSaleFilter,
            [key]: value
        };
        if (key === 'status') setStatusFilter(value);
        if (key === 'is_for_sale') setIsForSaleFilter(value);
        
        router.get(route('super-admin.access-keys.index'), newFilters, { preserveState: true });
    };

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('super-admin.access-keys.store'), {
            onSuccess: () => reset()
        });
    };

    const copyToClipboard = (keyStr: string) => {
        navigator.clipboard.writeText(keyStr);
        setCopiedKey(keyStr);
        setTimeout(() => setCopiedKey(null), 2000);
    };

    const handleEdit = (key: AccessKey) => {
        setEditingKey(key);
        editForm.setData({
            duration_days: key.duration_days,
            is_for_sale: key.is_for_sale,
            price: key.price,
            plan_name: key.plan_name || '',
        });
        setIsEditOpen(true);
    };

    const submitEdit = (e: React.FormEvent) => {
        e.preventDefault();
        if (!editingKey) return;

        editForm.put(route('super-admin.access-keys.update', editingKey.id), {
            onSuccess: () => {
                setIsEditOpen(false);
                setEditingKey(null);
            }
        });
    };

    const handleDelete = (key: AccessKey) => {
        if (confirm('Are you sure you want to delete this access key? This action cannot be undone.')) {
            router.delete(route('super-admin.access-keys.destroy', key.id));
        }
    };

    return (
        <AuthenticatedLayout
            header={<h2 className="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">Access Key Management</h2>}
        >
            <Head title="Access Keys" />

            <div className="py-12">
                <div className="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">

                    <div className="bg-white dark:bg-gray-800 overflow-hidden shadow-sm sm:rounded-lg p-6 border-l-4 border-[#3e8189]">
                        <h3 className="text-lg font-medium mb-4 flex items-center gap-2">
                            <Key className="w-5 h-5 text-[#3e8189] dark:text-[#51cbce]" />
                            Generate Bulk Access Keys
                        </h3>
                        <form onSubmit={submit} className="space-y-4">
                            <div className="grid grid-cols-1 md:grid-cols-5 gap-4">
                                <div>
                                    <InputLabel htmlFor="duration_days" value="Duration (Days)" />
                                    <TextInput id="duration_days" type="number" className="mt-1 block w-full" value={data.duration_days} onChange={(e) => setData('duration_days', parseInt(e.target.value))} required />
                                    <InputError message={errors.duration_days} className="mt-2" />
                                </div>
                                <div>
                                    <InputLabel htmlFor="count" value="Quantity" />
                                    <TextInput id="count" type="number" className="mt-1 block w-full" value={data.count} onChange={(e) => setData('count', parseInt(e.target.value))} required />
                                    <InputError message={errors.count} className="mt-2" />
                                </div>
                                <div>
                                    <InputLabel htmlFor="plan_name" value="Plan Name (Optional)" />
                                    <TextInput id="plan_name" placeholder="e.g. Monthly" className="mt-1 block w-full" value={data.plan_name} onChange={(e) => setData('plan_name', e.target.value)} />
                                    <InputError message={errors.plan_name} className="mt-2" />
                                </div>
                                <div>
                                    <InputLabel htmlFor="price" value="Price (₦)" />
                                    <TextInput id="price" type="number" step="0.01" className="mt-1 block w-full" value={data.price} onChange={(e) => setData('price', e.target.value)} />
                                    <InputError message={errors.price} className="mt-2" />
                                </div>
                                <div className="flex items-center pt-8">
                                    <label className="flex items-center cursor-pointer">
                                        <input
                                            type="checkbox"
                                            checked={data.is_for_sale}
                                            onChange={(e) => setData('is_for_sale', e.target.checked)}
                                            className="rounded border-gray-300 text-[#3e8189] shadow-sm focus:ring-[#3e8189] dark:border-gray-700 dark:bg-gray-900"
                                        />
                                        <span className="ms-2 text-sm text-gray-600 dark:text-gray-400 font-semibold">Available for Sale</span>
                                    </label>
                                </div>
                            </div>
                            
                            <div className="flex justify-end">
                                <PrimaryButton disabled={processing}>
                                    Generate Keys
                                </PrimaryButton>
                            </div>
                        </form>
                    </div>

                    {/* Filters & Search */}
                    <div className="bg-white dark:bg-gray-800 p-6 rounded-xl shadow-sm border dark:border-gray-700 flex flex-col md:flex-row gap-4 items-center justify-between">
                        <div className="flex-1 w-full">
                            <label className="block text-xs font-bold text-gray-500 uppercase tracking-widest mb-1">Search Keys</label>
                            <div className="relative">
                                <input
                                    type="text"
                                    className="w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 rounded-md text-sm pl-3 pr-10 py-2"
                                    placeholder="Search by key, plan, or lab name..."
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
                                <option value="available">Available</option>
                                <option value="activated">Activated</option>
                            </select>
                        </div>

                        <div className="w-full md:w-48">
                            <label className="block text-xs font-bold text-gray-500 uppercase tracking-widest mb-1">For Sale</label>
                            <select
                                className="w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 rounded-md text-sm"
                                value={isForSaleFilter}
                                onChange={(e) => handleFilterChange('is_for_sale', e.target.value)}
                            >
                                <option value="all">All Types</option>
                                <option value="yes">Available for Sale</option>
                                <option value="no">Internal Key</option>
                            </select>
                        </div>
                    </div>

                    <div className="bg-white dark:bg-gray-800 overflow-hidden shadow-sm sm:rounded-lg">
                        <div className="p-6 text-gray-900 dark:text-gray-100 border-b border-gray-200 dark:border-gray-700 flex justify-between items-center">
                            <span>Available & Activated Keys ({keys.total} total)</span>
                        </div>
                        <div className="overflow-x-auto">
                            <table className="min-w-full divide-y divide-gray-200 dark:divide-gray-700">
                                <thead className="bg-gray-50 dark:bg-gray-900">
                                    <tr>
                                        <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Access Key</th>
                                        <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Duration</th>
                                        <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Status</th>
                                        <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Sales Plan</th>
                                        <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Assigned Lab</th>
                                        <th className="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">Actions</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-gray-200 dark:divide-gray-700">
                                    {keys.data.map((key) => (
                                        <tr key={key.id} className="hover:bg-gray-50 dark:hover:bg-gray-700/50 transition-colors">
                                            <td className="px-6 py-4 whitespace-nowrap font-mono text-sm">
                                                <div className="flex items-center gap-2">
                                                    <span className={key.is_activated ? 'text-gray-400 dark:text-gray-500' : 'text-[#3e8189] dark:text-[#51cbce] font-bold'}>
                                                        {key.key}
                                                    </span>
                                                    <button onClick={() => copyToClipboard(key.key)} className="text-gray-400 hover:text-gray-600 dark:hover:text-gray-200" title="Copy Key">
                                                        {copiedKey === key.key ? <Check className="w-4 h-4 text-green-500" /> : <Copy className="w-4 h-4" />}
                                                    </button>
                                                </div>
                                            </td>
                                            <td className="px-6 py-4 whitespace-nowrap text-sm">
                                                <div className="flex items-center gap-1.5">
                                                    <Clock className="w-3.5 h-3.5 text-gray-400" />
                                                    <span className="font-semibold">{key.plan_name || 'Custom'}</span>
                                                    <span className="text-gray-400 text-xs">({key.duration_days} Days)</span>
                                                </div>
                                            </td>
                                            <td className="px-6 py-4 whitespace-nowrap">
                                                {key.is_activated ? (
                                                    <div className="space-y-1">
                                                        <span className="px-2.5 py-1 text-xs rounded-full bg-green-100 text-green-800 dark:bg-green-950/30 dark:text-green-400 flex items-center w-fit gap-1 font-semibold">
                                                            <ShieldCheck className="w-3.5 h-3.5" /> Activated
                                                        </span>
                                                        {key.activated_at && (
                                                            <div className="text-[10px] text-gray-500 dark:text-gray-400 leading-tight space-y-0.5">
                                                                <div>Start: <span className="font-semibold text-gray-700 dark:text-gray-300">{new Date(key.activated_at).toLocaleDateString()}</span></div>
                                                                {key.expires_at && (
                                                                    <>
                                                                        <div>End: <span className="font-semibold text-gray-700 dark:text-gray-300">{new Date(key.expires_at).toLocaleDateString()}</span></div>
                                                                        <div className="mt-0.5">
                                                                            {(() => {
                                                                                const expiresAt = new Date(key.expires_at);
                                                                                const now = new Date();
                                                                                const diffTime = expiresAt.getTime() - now.getTime();
                                                                                const diffDays = Math.ceil(diffTime / (1000 * 60 * 60 * 24));
                                                                                if (diffDays < 0) {
                                                                                    return <span className="text-red-500 font-extrabold text-[9px] uppercase">(Expired)</span>;
                                                                                } else if (diffDays === 0) {
                                                                                    return <span className="text-amber-500 font-extrabold text-[9px] uppercase">(Expires Today)</span>;
                                                                                } else {
                                                                                    return <span className="text-gray-600 dark:text-gray-400 font-bold text-[9px] uppercase">({diffDays} days left)</span>;
                                                                                }
                                                                            })()}
                                                                        </div>
                                                                    </>
                                                                )}
                                                            </div>
                                                        )}
                                                    </div>
                                                ) : (
                                                    <span className="px-2.5 py-1 text-xs rounded-full bg-blue-100 text-blue-800 dark:bg-blue-950/30 dark:text-blue-400 font-semibold">
                                                        Available
                                                    </span>
                                                )}
                                            </td>
                                            <td className="px-6 py-4 whitespace-nowrap text-sm">
                                                {key.is_for_sale ? (
                                                    <span className="px-2.5 py-1 text-xs rounded-full bg-[#3e8189]/10 text-[#3e8189] dark:bg-[#51cbce]/15 dark:text-[#51cbce] font-bold flex items-center w-fit gap-1">
                                                        <Tag className="w-3 h-3" /> Shop: ₦{parseFloat(key.price).toFixed(2)}
                                                    </span>
                                                ) : (
                                                    <span className="text-gray-400 dark:text-gray-500 text-xs italic">Internal Key</span>
                                                )}
                                            </td>
                                            <td className="px-6 py-4 whitespace-nowrap text-sm font-semibold">
                                                {key.lab?.name || <span className="text-gray-400 dark:text-gray-600 font-normal">Unassigned</span>}
                                            </td>
                                            <td className="px-6 py-4 whitespace-nowrap text-right text-sm">
                                                <div className="flex justify-end gap-2">
                                                    <button
                                                        onClick={() => handleEdit(key)}
                                                        disabled={key.is_activated}
                                                        className="p-1.5 bg-gray-100 dark:bg-gray-800 text-gray-600 dark:text-gray-300 hover:text-[#3e8189] dark:hover:text-[#51cbce] disabled:opacity-40 disabled:pointer-events-none rounded-lg transition-colors"
                                                        title="Edit Key"
                                                    >
                                                        <Edit3 className="w-4 h-4" />
                                                    </button>
                                                    <button
                                                        onClick={() => handleDelete(key)}
                                                        disabled={key.is_activated}
                                                        className="p-1.5 bg-gray-100 dark:bg-gray-800 text-gray-600 dark:text-gray-300 hover:text-red-600 dark:hover:text-red-400 disabled:opacity-40 disabled:pointer-events-none rounded-lg transition-colors"
                                                        title="Delete Key"
                                                    >
                                                        <Trash2 className="w-4 h-4" />
                                                    </button>
                                                </div>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                        <div className="px-6 py-4 border-t border-gray-200 dark:border-gray-700 flex flex-col md:flex-row justify-between items-center gap-4 bg-gray-50/50 dark:bg-gray-900/10">
                            <div className="text-sm text-gray-500">
                                Showing {keys.data.length} of {keys.total} keys
                            </div>
                            <Pagination links={keys.links} />
                        </div>
                    </div>
                </div>
            </div>

            <Modal show={isEditOpen} onClose={() => setIsEditOpen(false)}>
                <form onSubmit={submitEdit} className="p-6">
                    <h2 className="text-lg font-medium text-gray-900 dark:text-gray-100 flex items-center gap-2 mb-4">
                        <Edit3 className="w-5 h-5 text-[#3e8189] dark:text-[#51cbce]" />
                        Edit Access Key: <span className="font-mono text-sm font-bold text-gray-500">{editingKey?.key}</span>
                    </h2>

                    <div className="space-y-4">
                        <div>
                            <InputLabel htmlFor="edit_duration" value="Duration (Days)" />
                            <TextInput id="edit_duration" type="number" className="mt-1 block w-full" value={editForm.data.duration_days} onChange={(e) => editForm.setData('duration_days', parseInt(e.target.value))} required />
                            <InputError message={editForm.errors.duration_days} className="mt-2" />
                        </div>
                        <div>
                            <InputLabel htmlFor="edit_plan_name" value="Plan Name" />
                            <TextInput id="edit_plan_name" className="mt-1 block w-full" value={editForm.data.plan_name} onChange={(e) => editForm.setData('plan_name', e.target.value)} />
                            <InputError message={editForm.errors.plan_name} className="mt-2" />
                        </div>
                        <div>
                            <InputLabel htmlFor="edit_price" value="Price (₦)" />
                            <TextInput id="edit_price" type="number" step="0.01" className="mt-1 block w-full" value={editForm.data.price} onChange={(e) => editForm.setData('price', e.target.value)} />
                            <InputError message={editForm.errors.price} className="mt-2" />
                        </div>
                        <div className="flex items-center">
                            <label className="flex items-center cursor-pointer">
                                <input
                                    type="checkbox"
                                    checked={editForm.data.is_for_sale}
                                    onChange={(e) => editForm.setData('is_for_sale', e.target.checked)}
                                    className="rounded border-gray-300 text-[#3e8189] shadow-sm focus:ring-[#3e8189] dark:border-gray-700 dark:bg-gray-900"
                                />
                                <span className="ms-2 text-sm text-gray-600 dark:text-gray-400 font-semibold">Available for Sale</span>
                            </label>
                        </div>
                    </div>

                    <div className="mt-6 flex justify-end gap-3">
                        <SecondaryButton onClick={() => setIsEditOpen(false)}>
                            Cancel
                        </SecondaryButton>
                        <PrimaryButton disabled={editForm.processing}>
                            Save Changes
                        </PrimaryButton>
                    </div>
                </form>
            </Modal>
        </AuthenticatedLayout>
    );
}
