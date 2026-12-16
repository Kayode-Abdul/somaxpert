import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, useForm, router } from '@inertiajs/react';
import { PageProps } from '@/types';
import PrimaryButton from '@/Components/PrimaryButton';
import TextInput from '@/Components/TextInput';
import InputLabel from '@/Components/InputLabel';
import InputError from '@/Components/InputError';
import Checkbox from '@/Components/Checkbox';
import { Search, Edit, Trash2, PackagePlus, Package, X } from 'lucide-react';
import { FormEventHandler, useMemo, useState } from 'react';

interface CatalogTest {
    id: number;
    test_name: string;
    test_code: string;
    price_walk_in: string | number;
    has_subtests?: boolean;
}

interface PackageRow {
    id: number;
    code: string;
    name: string;
    description: string | null;
    price_walk_in: string | number;
    price_hmo: string | number;
    price_doctor_referred: string | number;
    is_active: boolean;
    test_ids: number[];
    tests: CatalogTest[];
    list_price_sum: number;
    savings: number;
}

export default function Index({
    auth,
    packages,
    tests,
    filters,
}: PageProps<{
    packages: PackageRow[];
    tests: CatalogTest[];
    filters: { search?: string };
}>) {
    const currency = auth?.user?.lab?.currency || '₦';
    const { data, setData, post, patch, processing, errors, reset, clearErrors } = useForm({
        id: null as number | null,
        code: '',
        name: '',
        description: '',
        price_walk_in: '',
        price_hmo: '',
        price_doctor_referred: '',
        is_active: true,
        test_ids: [] as number[],
    });

    const [isEditing, setIsEditing] = useState(false);
    const [searchTerm, setSearchTerm] = useState(filters.search || '');
    const [testQuery, setTestQuery] = useState('');

    const selectedTests = useMemo(
        () => tests.filter((t) => data.test_ids.includes(t.id)),
        [tests, data.test_ids],
    );

    const listSum = selectedTests.reduce((sum, t) => sum + Number(t.price_walk_in || 0), 0);
    const packagePrice = Number(data.price_walk_in || 0);
    const savings = Math.max(0, listSum - packagePrice);

    const filteredCatalog = tests.filter((t) =>
        `${t.test_name} ${t.test_code}`.toLowerCase().includes(testQuery.toLowerCase()),
    );

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        if (isEditing && data.id) {
            patch(route('lab-packages.update', data.id), {
                onSuccess: () => {
                    reset();
                    setIsEditing(false);
                },
            });
        } else {
            post(route('lab-packages.store'), {
                onSuccess: () => reset(),
            });
        }
    };

    const handleEdit = (pkg: PackageRow) => {
        setIsEditing(true);
        clearErrors();
        setData({
            id: pkg.id,
            code: pkg.code,
            name: pkg.name,
            description: pkg.description || '',
            price_walk_in: String(pkg.price_walk_in ?? ''),
            price_hmo: String(pkg.price_hmo ?? ''),
            price_doctor_referred: String(pkg.price_doctor_referred ?? ''),
            is_active: pkg.is_active,
            test_ids: [...pkg.test_ids],
        });
    };

    const handleSearch = (e: React.FormEvent) => {
        e.preventDefault();
        router.get(route('lab-packages.index'), { search: searchTerm }, { preserveState: true });
    };

    const handleDelete = (pkg: PackageRow) => {
        if (confirm(`Delete package "${pkg.name}"? Existing sales keep their history.`)) {
            router.delete(route('lab-packages.destroy', pkg.id));
        }
    };

    const toggleTest = (testId: number) => {
        if (data.test_ids.includes(testId)) {
            setData(
                'test_ids',
                data.test_ids.filter((id) => id !== testId),
            );
        } else {
            setData('test_ids', [...data.test_ids, testId]);
        }
    };

    const suggestPackagePrice = () => {
        if (listSum <= 0) return;
        const amount = listSum.toFixed(2);
        setData((d) => ({
            ...d,
            price_walk_in: amount,
            price_hmo: d.price_hmo || amount,
            price_doctor_referred: d.price_doctor_referred || amount,
        }));
    };

    return (
        <AuthenticatedLayout
            header={<h2 className="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">Lab Packages</h2>}
        >
            <Head title="Lab Packages" />

            <div className="py-12">
                <div className="max-w-7xl mx-auto sm:px-6 lg:px-8">
                    <div className="mb-4 text-sm text-gray-600 dark:text-gray-400">
                        Packages are commercial bundles. Member tests keep their own subtests, ranges, and result workflows — only the sell price changes.
                    </div>

                    <div className="grid grid-cols-1 lg:grid-cols-3 gap-6">
                        <div className="lg:col-span-1">
                            <div className="bg-white dark:bg-gray-800 overflow-hidden shadow-sm sm:rounded-lg p-6">
                                <h3 className="text-lg font-medium text-gray-900 dark:text-gray-100 mb-4 flex items-center">
                                    <PackagePlus className="h-5 w-5 mr-2 text-indigo-500" />
                                    {isEditing ? 'Edit Package' : 'Create Package'}
                                </h3>

                                <form onSubmit={submit} className="space-y-4">
                                    <div className="grid grid-cols-2 gap-3">
                                        <div>
                                            <InputLabel htmlFor="code" value="Code" />
                                            <TextInput
                                                id="code"
                                                className="mt-1 block w-full"
                                                value={data.code}
                                                onChange={(e) => setData('code', e.target.value.toUpperCase())}
                                                required
                                                placeholder="EXEC-CHK"
                                            />
                                            <InputError message={errors.code} className="mt-2" />
                                        </div>
                                        <div className="flex items-end pb-2">
                                            <div className="flex items-center gap-2">
                                                <Checkbox
                                                    id="is_active"
                                                    checked={data.is_active}
                                                    onChange={(e) => setData('is_active', e.target.checked)}
                                                />
                                                <InputLabel htmlFor="is_active" value="Active" />
                                            </div>
                                        </div>
                                    </div>

                                    <div>
                                        <InputLabel htmlFor="name" value="Package Name" />
                                        <TextInput
                                            id="name"
                                            className="mt-1 block w-full"
                                            value={data.name}
                                            onChange={(e) => setData('name', e.target.value)}
                                            required
                                            placeholder="Executive Checkup"
                                        />
                                        <InputError message={errors.name} className="mt-2" />
                                    </div>

                                    <div>
                                        <InputLabel htmlFor="description" value="Description" />
                                        <textarea
                                            id="description"
                                            className="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 rounded-md shadow-sm"
                                            value={data.description}
                                            onChange={(e) => setData('description', e.target.value)}
                                            rows={2}
                                        />
                                    </div>

                                    <div className="grid grid-cols-1 gap-3">
                                        <div>
                                            <div className="flex justify-between items-center">
                                                <InputLabel htmlFor="price_walk_in" value={`Walk-in Price (${currency})`} />
                                                <button
                                                    type="button"
                                                    onClick={suggestPackagePrice}
                                                    className="text-[11px] text-indigo-600 hover:underline"
                                                >
                                                    Use list sum
                                                </button>
                                            </div>
                                            <TextInput
                                                id="price_walk_in"
                                                type="number"
                                                step="any"
                                                min="0"
                                                className="mt-1 block w-full"
                                                value={data.price_walk_in}
                                                onChange={(e) => setData('price_walk_in', e.target.value)}
                                                required
                                            />
                                            <InputError message={errors.price_walk_in} className="mt-2" />
                                        </div>
                                        <div className="grid grid-cols-2 gap-3">
                                            <div>
                                                <InputLabel htmlFor="price_hmo" value={`HMO (${currency})`} />
                                                <TextInput
                                                    id="price_hmo"
                                                    type="number"
                                                    step="any"
                                                    min="0"
                                                    className="mt-1 block w-full"
                                                    value={data.price_hmo}
                                                    onChange={(e) => setData('price_hmo', e.target.value)}
                                                />
                                            </div>
                                            <div>
                                                <InputLabel htmlFor="price_doctor_referred" value={`Hospital (${currency})`} />
                                                <TextInput
                                                    id="price_doctor_referred"
                                                    type="number"
                                                    step="any"
                                                    min="0"
                                                    className="mt-1 block w-full"
                                                    value={data.price_doctor_referred}
                                                    onChange={(e) => setData('price_doctor_referred', e.target.value)}
                                                />
                                            </div>
                                        </div>
                                    </div>

                                    <div className="rounded-md border border-dashed border-gray-300 dark:border-gray-600 p-3 text-xs text-gray-600 dark:text-gray-300 space-y-1">
                                        <div className="flex justify-between">
                                            <span>Member list sum</span>
                                            <span className="font-semibold">{currency}{listSum.toLocaleString()}</span>
                                        </div>
                                        <div className="flex justify-between">
                                            <span>Package price</span>
                                            <span className="font-semibold">{currency}{packagePrice.toLocaleString()}</span>
                                        </div>
                                        <div className="flex justify-between text-emerald-700 dark:text-emerald-400">
                                            <span>Savings vs list</span>
                                            <span className="font-semibold">{currency}{savings.toLocaleString()}</span>
                                        </div>
                                    </div>

                                    <div>
                                        <InputLabel value="Member Tests *" />
                                        <TextInput
                                            className="mt-1 block w-full"
                                            value={testQuery}
                                            onChange={(e) => setTestQuery(e.target.value)}
                                            placeholder="Search catalog…"
                                        />
                                        <div className="mt-2 max-h-40 overflow-y-auto border rounded-md dark:border-gray-700">
                                            {filteredCatalog.map((test) => {
                                                const checked = data.test_ids.includes(test.id);
                                                return (
                                                    <label
                                                        key={test.id}
                                                        className={`flex items-start gap-2 px-3 py-2 text-sm cursor-pointer border-b last:border-0 dark:border-gray-700 ${
                                                            checked ? 'bg-indigo-50 dark:bg-indigo-900/20' : ''
                                                        }`}
                                                    >
                                                        <input
                                                            type="checkbox"
                                                            className="mt-1 rounded border-gray-300 text-indigo-600"
                                                            checked={checked}
                                                            onChange={() => toggleTest(test.id)}
                                                        />
                                                        <span className="flex-1">
                                                            <span className="font-medium text-gray-900 dark:text-gray-100">{test.test_name}</span>
                                                            <span className="text-xs text-gray-500 ml-1">({test.test_code})</span>
                                                            {test.has_subtests ? (
                                                                <span className="ml-2 text-[10px] uppercase tracking-wide text-amber-600">has subtests</span>
                                                            ) : null}
                                                            <div className="text-xs text-gray-500">
                                                                {currency}{Number(test.price_walk_in || 0).toLocaleString()}
                                                            </div>
                                                        </span>
                                                    </label>
                                                );
                                            })}
                                        </div>
                                        {selectedTests.length > 0 && (
                                            <div className="mt-2 flex flex-wrap gap-1">
                                                {selectedTests.map((t) => (
                                                    <span
                                                        key={t.id}
                                                        className="inline-flex items-center gap-1 text-[11px] bg-gray-100 dark:bg-gray-700 px-2 py-1 rounded"
                                                    >
                                                        {t.test_code}
                                                        <button type="button" onClick={() => toggleTest(t.id)}>
                                                            <X className="h-3 w-3" />
                                                        </button>
                                                    </span>
                                                ))}
                                            </div>
                                        )}
                                        <InputError message={errors.test_ids} className="mt-2" />
                                    </div>

                                    <div className="flex items-center justify-end pt-4 border-t dark:border-gray-700">
                                        {isEditing && (
                                            <button
                                                type="button"
                                                onClick={() => {
                                                    setIsEditing(false);
                                                    reset();
                                                }}
                                                className="mr-4 text-sm text-gray-600 dark:text-gray-400 underline"
                                            >
                                                Cancel
                                            </button>
                                        )}
                                        <PrimaryButton disabled={processing || data.test_ids.length === 0}>
                                            {isEditing ? 'Update Package' : 'Create Package'}
                                        </PrimaryButton>
                                    </div>
                                </form>
                            </div>
                        </div>

                        <div className="lg:col-span-2">
                            <div className="bg-white dark:bg-gray-800 shadow-sm sm:rounded-lg overflow-hidden">
                                <div className="p-6 border-b border-gray-200 dark:border-gray-700">
                                    <form onSubmit={handleSearch} className="flex gap-4">
                                        <div className="relative flex-1">
                                            <div className="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                                                <Search className="h-5 w-5 text-gray-400" />
                                            </div>
                                            <input
                                                type="text"
                                                className="pl-10 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 rounded-md shadow-sm"
                                                placeholder="Search packages…"
                                                value={searchTerm}
                                                onChange={(e) => setSearchTerm(e.target.value)}
                                            />
                                        </div>
                                        <PrimaryButton type="submit">Search</PrimaryButton>
                                    </form>
                                </div>

                                <div className="divide-y dark:divide-gray-700">
                                    {packages.length === 0 && (
                                        <div className="p-8 text-center text-gray-500">No packages yet.</div>
                                    )}
                                    {packages.map((pkg) => (
                                        <div key={pkg.id} className="p-5 flex gap-4 items-start">
                                            <div className="mt-1 text-indigo-500">
                                                <Package className="h-5 w-5" />
                                            </div>
                                            <div className="flex-1 min-w-0">
                                                <div className="flex flex-wrap items-center gap-2">
                                                    <h4 className="font-semibold text-gray-900 dark:text-gray-100">{pkg.name}</h4>
                                                    <span className="text-xs text-gray-500 font-mono">{pkg.code}</span>
                                                    {!pkg.is_active && (
                                                        <span className="text-[10px] uppercase bg-gray-200 dark:bg-gray-700 px-2 py-0.5 rounded">Inactive</span>
                                                    )}
                                                </div>
                                                {pkg.description && (
                                                    <p className="text-sm text-gray-500 mt-1">{pkg.description}</p>
                                                )}
                                                <div className="mt-2 text-sm">
                                                    <span className="font-bold text-indigo-600 dark:text-indigo-400">
                                                        {currency}{Number(pkg.price_walk_in).toLocaleString()}
                                                    </span>
                                                    <span className="text-gray-500 ml-2">
                                                        list {currency}{Number(pkg.list_price_sum).toLocaleString()}
                                                        {pkg.savings > 0 ? ` · save ${currency}${Number(pkg.savings).toLocaleString()}` : ''}
                                                    </span>
                                                </div>
                                                <div className="mt-2 flex flex-wrap gap-1">
                                                    {pkg.tests.map((t) => (
                                                        <span
                                                            key={t.id}
                                                            className="text-[11px] px-2 py-1 rounded bg-gray-50 dark:bg-gray-900 border dark:border-gray-700"
                                                        >
                                                            {t.test_name}
                                                            {t.has_subtests ? ' · subtests' : ''}
                                                        </span>
                                                    ))}
                                                </div>
                                            </div>
                                            <div className="flex gap-2 shrink-0">
                                                <button
                                                    type="button"
                                                    onClick={() => handleEdit(pkg)}
                                                    className="p-2 text-indigo-600 hover:bg-indigo-50 dark:hover:bg-indigo-900/20 rounded"
                                                >
                                                    <Edit className="h-4 w-4" />
                                                </button>
                                                <button
                                                    type="button"
                                                    onClick={() => handleDelete(pkg)}
                                                    className="p-2 text-red-600 hover:bg-red-50 dark:hover:bg-red-900/20 rounded"
                                                >
                                                    <Trash2 className="h-4 w-4" />
                                                </button>
                                            </div>
                                        </div>
                                    ))}
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
