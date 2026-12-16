import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, useForm } from '@inertiajs/react';
import { PageProps } from '@/types';
import PrimaryButton from '@/Components/PrimaryButton';
import TextInput from '@/Components/TextInput';
import InputLabel from '@/Components/InputLabel';
import InputError from '@/Components/InputError';
import { Transition } from '@headlessui/react';
import { Building2, Save, Plus, Trash2 } from 'lucide-react';
import { FormEvent, useEffect, useMemo, useRef, useState } from 'react';

interface HiddenSignatureDepartment {
    name: string;
    hide_when_verified: boolean;
}

interface SignatoryDepartmentRule {
    name: string;
    mode: 'single' | 'dual';
}

interface SignatoryRules {
    default_mode: 'single' | 'dual';
    departments: SignatoryDepartmentRule[];
}

interface Lab {
    id: number;
    name: string;
    email: string | null;
    phone: string | null;
    address: string | null;
    header_url?: string;
    footer_url?: string;
    signature_pad_url?: string;
    sync_url: string | null;
    order_prefix: string | null;
    sample_prefix: string | null;
    currency: string | null;
    pdf_margin_top: string;
    pdf_margin_bottom: string;
    web_margin_top: string;
    web_margin_bottom: string;
    hidden_signature_departments?: HiddenSignatureDepartment[];
    signatory_rules?: SignatoryRules | null;
    qc_block_verify_on_fail?: boolean;
    show_amended_indicator?: boolean;
}

interface DepartmentOption {
    id: number;
    name: string;
}

export default function Settings({
    auth,
    lab,
    departments = [],
    status,
}: PageProps<{ lab: Lab; departments?: DepartmentOption[]; status?: string }>) {
    const [activeTab, setActiveTab] = useState('general');
    const headerInputRef = useRef<HTMLInputElement>(null);
    const footerInputRef = useRef<HTMLInputElement>(null);
    const signaturePadInputRef = useRef<HTMLInputElement>(null);

    const { data, setData, post, processing, errors, recentlySuccessful, clearErrors, transform } = useForm({
        name: lab?.name || '',
        email: lab?.email || '',
        phone: lab?.phone || '',
        address: lab?.address || '',
        currency: lab?.currency || '₦',
        sync_url: lab?.sync_url || '',
        order_prefix: lab?.order_prefix || '',
        sample_prefix: lab?.sample_prefix || '',
        pdf_margin_top: lab?.pdf_margin_top || '1.20',
        pdf_margin_bottom: lab?.pdf_margin_bottom || '45',
        web_margin_top: lab?.web_margin_top || '1.80',
        web_margin_bottom: lab?.web_margin_bottom || '4.5',
        header_image: null as File | null,
        footer_image: null as File | null,
        signature_pad_image: null as File | null,
        hidden_signature_departments: lab?.hidden_signature_departments || [],
        signatory_rules: {
            default_mode: lab?.signatory_rules?.default_mode === 'dual' ? 'dual' : 'single',
            departments: lab?.signatory_rules?.departments || [],
        } as SignatoryRules,
        qc_block_verify_on_fail: !!lab?.qc_block_verify_on_fail,
        // Default on when unset so existing high-lab behaviour is preserved.
        show_amended_indicator: lab?.show_amended_indicator !== false,
    });

    // Always send 1/0 so unchecked flags are not dropped on multipart/FormData posts.
    transform((form) => ({
        ...form,
        qc_block_verify_on_fail: form.qc_block_verify_on_fail ? 1 : 0,
        show_amended_indicator: form.show_amended_indicator ? 1 : 0,
    }));

    const headerPreviewUrl = useMemo(
        () => (data.header_image ? URL.createObjectURL(data.header_image) : null),
        [data.header_image],
    );
    const footerPreviewUrl = useMemo(
        () => (data.footer_image ? URL.createObjectURL(data.footer_image) : null),
        [data.footer_image],
    );
    const signaturePadPreviewUrl = useMemo(
        () => (data.signature_pad_image ? URL.createObjectURL(data.signature_pad_image) : null),
        [data.signature_pad_image],
    );

    useEffect(() => {
        return () => {
            if (headerPreviewUrl) URL.revokeObjectURL(headerPreviewUrl);
        };
    }, [headerPreviewUrl]);

    useEffect(() => {
        return () => {
            if (footerPreviewUrl) URL.revokeObjectURL(footerPreviewUrl);
        };
    }, [footerPreviewUrl]);

    useEffect(() => {
        return () => {
            if (signaturePadPreviewUrl) URL.revokeObjectURL(signaturePadPreviewUrl);
        };
    }, [signaturePadPreviewUrl]);

    if (!lab) {
        return (
            <AuthenticatedLayout
                header={<h2 className="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">Laboratory Profile</h2>}
            >
                <div className="py-12">
                    <div className="max-w-7xl mx-auto sm:px-6 lg:px-8">
                        <div className="bg-white dark:bg-gray-800 p-6 shadow sm:rounded-lg text-center">
                            <p className="text-gray-600 dark:text-gray-400 font-medium">No laboratory settings found for your account.</p>
                        </div>
                    </div>
                </div>
            </AuthenticatedLayout>
        );
    }

    const submit = (e: FormEvent) => {
        e.preventDefault();
        clearErrors();
        // Plain POST + FormData (same pattern as lab logo). Avoid _method=PATCH —
        // many live hosts return 403 Forbidden on method-override + multipart.
        post(route('lab.settings.update'), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                setData((prev) => ({
                    ...prev,
                    header_image: null,
                    footer_image: null,
                    signature_pad_image: null,
                }));
                if (headerInputRef.current) headerInputRef.current.value = '';
                if (footerInputRef.current) footerInputRef.current.value = '';
                if (signaturePadInputRef.current) signaturePadInputRef.current.value = '';
            },
        });
    };

    const tabs = [
        { id: 'general', name: 'General Information' },
        { id: 'branding', name: 'Branding & Layout' },
        { id: 'advanced', name: 'Advanced & Rules' },
    ];

    return (
        <AuthenticatedLayout
            header={<h2 className="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">Laboratory Profile</h2>}
        >
            <Head title="Lab Settings" />

            <div className="py-12">
                <div className="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">
                    <div className="p-4 sm:p-8 bg-white dark:bg-gray-800 shadow sm:rounded-lg">
                        <section className="max-w-3xl">
                            <header>
                                <h2 className="text-lg font-medium text-gray-900 dark:text-gray-100 flex items-center gap-2">
                                    <Building2 className="w-5 h-5 text-indigo-500" />
                                    Laboratory Information
                                </h2>
                                <p className="mt-1 text-sm text-gray-600 dark:text-gray-400">
                                    Update your laboratory's public identity and contact details.
                                </p>
                            </header>

                            <div className="border-b border-gray-200 dark:border-gray-700 mt-6 mb-6">
                                <nav className="-mb-px flex space-x-8 overflow-x-auto" aria-label="Tabs">
                                    {tabs.map((tab) => (
                                        <button
                                            key={tab.id}
                                            type="button"
                                            onClick={() => setActiveTab(tab.id)}
                                            className={`
                                                whitespace-nowrap py-4 px-1 border-b-2 font-medium text-sm transition-colors
                                                ${activeTab === tab.id
                                                    ? 'border-indigo-500 text-indigo-600 dark:text-indigo-400'
                                                    : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300 dark:text-gray-400 dark:hover:text-gray-300'
                                                }
                                            `}
                                        >
                                            {tab.name}
                                        </button>
                                    ))}
                                </nav>
                            </div>

                            <form onSubmit={submit} className="space-y-6">
                                {/* GENERAL TAB */}
                                {activeTab === 'general' && (
                                    <div className="space-y-6 animate-fade-in-up">
                                        <div>
                                            <InputLabel htmlFor="name" value="Laboratory Name" />
                                            <TextInput
                                                id="name"
                                                className="mt-1 block w-full"
                                                value={data.name}
                                                onChange={(e) => setData('name', e.target.value)}
                                                required
                                                isFocused
                                                autoComplete="name"
                                            />
                                            <InputError message={errors.name} className="mt-2" />
                                        </div>

                                        <div>
                                            <InputLabel htmlFor="email" value="Official Email" />
                                            <TextInput
                                                id="email"
                                                type="email"
                                                className="mt-1 block w-full"
                                                value={data.email}
                                                onChange={(e) => setData('email', e.target.value)}
                                                autoComplete="email"
                                            />
                                            <InputError message={errors.email} className="mt-2" />
                                        </div>

                                        <div>
                                            <InputLabel htmlFor="phone" value="Contact Phone" />
                                            <TextInput
                                                id="phone"
                                                type="text"
                                                className="mt-1 block w-full"
                                                value={data.phone}
                                                onChange={(e) => setData('phone', e.target.value)}
                                                autoComplete="tel"
                                            />
                                            <InputError message={errors.phone} className="mt-2" />
                                        </div>

                                        <div>
                                            <InputLabel htmlFor="address" value="Physical Address" />
                                            <textarea
                                                id="address"
                                                className="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-indigo-500 dark:focus:border-indigo-600 focus:ring-indigo-500 dark:focus:ring-indigo-600 rounded-md shadow-sm"
                                                value={data.address}
                                                onChange={(e) => setData('address', e.target.value)}
                                                rows={3}
                                            />
                                            <InputError message={errors.address} className="mt-2" />
                                        </div>

                                        <div>
                                            <InputLabel htmlFor="currency" value="Lab Currency" />
                                            <select
                                                id="currency"
                                                className="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-indigo-500 dark:focus:border-indigo-600 focus:ring-indigo-500 dark:focus:ring-indigo-600 rounded-md shadow-sm"
                                                value={data.currency}
                                                onChange={(e) => setData('currency', e.target.value)}
                                            >
                                                <option value="₦">Naira (₦)</option>
                                                <option value="$">US Dollar ($)</option>
                                                <option value="£">British Pound (£)</option>
                                                <option value="€">Euro (€)</option>
                                                <option value="GHS">Ghanaian Cedi (GHS)</option>
                                                <option value="KES">Kenyan Shilling (KES)</option>
                                                <option value="ZAR">South African Rand (ZAR)</option>
                                                <option value="CFA">CFA Franc (CFA)</option>
                                                <option value="RWF">Rwandan Franc (RWF)</option>
                                                <option value="UGX">Ugandan Shilling (UGX)</option>
                                                <option value="TZS">Tanzanian Shilling (TZS)</option>
                                                <option value="₹">Indian Rupee (₹)</option>
                                                <option value="CAD">Canadian Dollar (CAD)</option>
                                                <option value="AUD">Australian Dollar (AUD)</option>
                                            </select>
                                            <InputError message={errors.currency} className="mt-2" />
                                        </div>
                                    </div>
                                )}

                                {/* BRANDING TAB */}
                                {activeTab === 'branding' && (
                                    <div className="space-y-6 animate-fade-in-up">
                                        <div className="grid grid-cols-1 md:grid-cols-2 gap-6 p-4 bg-gray-50 dark:bg-gray-900/50 rounded-lg border border-gray-200 dark:border-gray-700">
                                            <div className="col-span-full">
                                                <h3 className="text-sm font-bold text-gray-800 dark:text-gray-200 uppercase tracking-widest mb-1">Custom Prefixes Setup</h3>
                                                <p className="text-xs text-gray-500 mb-3">Add optional prefixes to your generated laboratory IDs.</p>
                                            </div>
                                            <div>
                                                <InputLabel htmlFor="order_prefix" value="Order Prefix" />
                                                <TextInput
                                                    id="order_prefix"
                                                    type="text"
                                                    className="mt-1 block w-full"
                                                    value={data.order_prefix}
                                                    onChange={(e) => setData('order_prefix', e.target.value.toUpperCase())}
                                                    placeholder="e.g. GD"
                                                />
                                                <p className="mt-1 text-[10px] text-gray-500 italic">Result: GD-001/26 (Leave blank for standard 001/26)</p>
                                                <InputError message={errors.order_prefix} className="mt-2" />
                                            </div>

                                            <div>
                                                <InputLabel htmlFor="sample_prefix" value="Sample Prefix" />
                                                <TextInput
                                                    id="sample_prefix"
                                                    type="text"
                                                    className="mt-1 block w-full"
                                                    value={data.sample_prefix}
                                                    onChange={(e) => setData('sample_prefix', e.target.value.toUpperCase())}
                                                    placeholder="e.g. GD"
                                                />
                                                <p className="mt-1 text-[10px] text-gray-500 italic">Result: GD-20260619-0001 (Default: SMP)</p>
                                                <InputError message={errors.sample_prefix} className="mt-2" />
                                            </div>
                                        </div>

                                        <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
                                            <div>
                                                <InputLabel htmlFor="header_image" value="Result PDF Header Image" />
                                                <p className="text-xs text-gray-500 mb-2">Upload an image to appear at the top of test results (e.g., Logo & Info).</p>
                                                <input
                                                    type="file"
                                                    id="header_image"
                                                    name="header_image"
                                                    ref={headerInputRef}
                                                    className="block w-full text-sm text-gray-500
                                                        file:mr-4 file:py-2 file:px-4
                                                        file:rounded-md file:border-0
                                                        file:text-sm file:font-semibold
                                                        file:bg-indigo-50 file:text-indigo-700
                                                        hover:file:bg-indigo-100 dark:file:bg-indigo-900 dark:file:text-indigo-300"
                                                    onChange={(e) => setData('header_image', e.target.files?.[0] ?? null)}
                                                    accept="image/png,image/jpeg,image/jpg,image/webp,image/gif"
                                                />
                                                {data.header_image && (
                                                    <p className="mt-1 text-xs text-indigo-600 dark:text-indigo-400">
                                                        Selected: {data.header_image.name}
                                                    </p>
                                                )}
                                                <InputError message={errors.header_image} className="mt-2" />
                                                {(headerPreviewUrl || lab.header_url) && (
                                                    <div className="mt-2">
                                                        <p className="text-xs text-gray-400 mb-1">
                                                            {headerPreviewUrl ? 'New Header Preview:' : 'Current Header:'}
                                                        </p>
                                                        <img
                                                            src={headerPreviewUrl || lab.header_url}
                                                            alt="Header"
                                                            className="h-16 object-contain border rounded bg-white"
                                                        />
                                                    </div>
                                                )}
                                            </div>

                                            <div>
                                                <InputLabel htmlFor="footer_image" value="Result PDF Footer Image" />
                                                <p className="text-xs text-gray-500 mb-2">Upload an image to appear at the bottom of test results.</p>
                                                <input
                                                    type="file"
                                                    id="footer_image"
                                                    name="footer_image"
                                                    ref={footerInputRef}
                                                    className="block w-full text-sm text-gray-500
                                                        file:mr-4 file:py-2 file:px-4
                                                        file:rounded-md file:border-0
                                                        file:text-sm file:font-semibold
                                                        file:bg-indigo-50 file:text-indigo-700
                                                        hover:file:bg-indigo-100 dark:file:bg-indigo-900 dark:file:text-indigo-300"
                                                    onChange={(e) => setData('footer_image', e.target.files?.[0] ?? null)}
                                                    accept="image/png,image/jpeg,image/jpg,image/webp,image/gif"
                                                />
                                                {data.footer_image && (
                                                    <p className="mt-1 text-xs text-indigo-600 dark:text-indigo-400">
                                                        Selected: {data.footer_image.name}
                                                    </p>
                                                )}
                                                <InputError message={errors.footer_image} className="mt-2" />
                                                {(footerPreviewUrl || lab.footer_url) && (
                                                    <div className="mt-2">
                                                        <p className="text-xs text-gray-400 mb-1">
                                                            {footerPreviewUrl ? 'New Footer Preview:' : 'Current Footer:'}
                                                        </p>
                                                        <img
                                                            src={footerPreviewUrl || lab.footer_url}
                                                            alt="Footer"
                                                            className="h-16 object-contain border rounded bg-white"
                                                        />
                                                    </div>
                                                )}
                                            </div>
                                        </div>
                                        <div className="grid grid-cols-1 md:grid-cols-2 gap-6 p-4 bg-gray-50 dark:bg-gray-900/50 rounded-lg border border-gray-200 dark:border-gray-700">
                                            <div className="col-span-full">
                                                <h3 className="text-sm font-bold text-gray-800 dark:text-gray-200 uppercase tracking-widest mb-1">Header Spacing (Adjustment)</h3>
                                                <p className="text-xs text-gray-500 mb-3">Adjust the space at the top of results if your pre-printed header is taller or shorter than average.</p>
                                            </div>
                                            <div>
                                                <InputLabel htmlFor="pdf_margin_top" value="PDF Header Top (Inches)" />
                                                <TextInput
                                                    id="pdf_margin_top"
                                                    type="number"
                                                    step="0.05"
                                                    className="mt-1 block w-full"
                                                    value={data.pdf_margin_top}
                                                    onChange={(e) => setData('pdf_margin_top', e.target.value)}
                                                />
                                                <p className="mt-1 text-[10px] text-gray-500 italic">Default: 1.20 | Recommended: 1.0 - 1.5</p>
                                                <InputError message={errors.pdf_margin_top} className="mt-2" />
                                            </div>

                                            <div>
                                                <InputLabel htmlFor="web_margin_top" value="Web Print Header Top (CM)" />
                                                <TextInput
                                                    id="web_margin_top"
                                                    type="number"
                                                    step="0.05"
                                                    className="mt-1 block w-full"
                                                    value={data.web_margin_top}
                                                    onChange={(e) => setData('web_margin_top', e.target.value)}
                                                />
                                                <p className="mt-1 text-[10px] text-gray-500 italic">Default: 1.80 | Recommended: 1.5 - 2.5</p>
                                                <InputError message={errors.web_margin_top} className="mt-2" />
                                            </div>
                                        </div>

                                        <div className="grid grid-cols-1 md:grid-cols-2 gap-6 p-4 bg-gray-50 dark:bg-gray-900/50 rounded-lg border border-gray-200 dark:border-gray-700">
                                            <div className="col-span-full">
                                                <h3 className="text-sm font-bold text-gray-800 dark:text-gray-200 uppercase tracking-widest mb-1">Footer Spacing (Adjustment)</h3>
                                                <p className="text-xs text-gray-500 mb-3">Adjust the space at the bottom of results if your pre-printed footer is taller or shorter than average.</p>
                                            </div>
                                            <div>
                                                <InputLabel htmlFor="pdf_margin_bottom" value="PDF Footer Bottom (MM)" />
                                                <TextInput
                                                    id="pdf_margin_bottom"
                                                    type="number"
                                                    step="1"
                                                    className="mt-1 block w-full"
                                                    value={data.pdf_margin_bottom}
                                                    onChange={(e) => setData('pdf_margin_bottom', e.target.value)}
                                                />
                                                <p className="mt-1 text-[10px] text-gray-500 italic">Default: 45 | Recommended: 30 - 60</p>
                                                <InputError message={errors.pdf_margin_bottom} className="mt-2" />
                                            </div>

                                            <div>
                                                <InputLabel htmlFor="web_margin_bottom" value="Web Print Footer Bottom (CM)" />
                                                <TextInput
                                                    id="web_margin_bottom"
                                                    type="number"
                                                    step="0.05"
                                                    className="mt-1 block w-full"
                                                    value={data.web_margin_bottom}
                                                    onChange={(e) => setData('web_margin_bottom', e.target.value)}
                                                />
                                                <p className="mt-1 text-[10px] text-gray-500 italic">Default: 4.5 | Recommended: 3.0 - 6.0</p>
                                                <InputError message={errors.web_margin_bottom} className="mt-2" />
                                            </div>
                                        </div>
                                    </div>
                                )}

                                {/* ADVANCED TAB */}
                                {activeTab === 'advanced' && (
                                    <div className="space-y-6 animate-fade-in-up">
                                        <div className="p-4 bg-indigo-50 dark:bg-indigo-900/30 rounded-lg border border-indigo-100 dark:border-indigo-800">
                                            <InputLabel htmlFor="sync_url" value="Live Server Sync URL" />
                                            <p className="text-xs text-indigo-600 dark:text-indigo-400 mb-2">
                                                The cloud server address where your offline data is backed up. Leave blank to use the default <code>https://somaxpert.com/api/sync</code>.
                                            </p>
                                            <TextInput
                                                id="sync_url"
                                                type="url"
                                                className="mt-1 block w-full"
                                                value={data.sync_url}
                                                onChange={(e) => setData('sync_url', e.target.value)}
                                                placeholder="https://somaxpert.com/api/sync"
                                            />
                                            <InputError message={errors.sync_url} className="mt-2" />
                                        </div>

                                        {/* Report Signatory Mode */}
                                        <div className="p-4 bg-gray-50 dark:bg-gray-900/50 rounded-lg border border-gray-200 dark:border-gray-700 space-y-4">
                                            <div>
                                                <h3 className="text-sm font-bold text-gray-800 dark:text-gray-200 uppercase tracking-widest mb-1">Report Signatory Mode</h3>
                                                <p className="text-xs text-gray-500">
                                                    Single shows the verifier only (current behaviour). Dual places the staff who entered the result above the admin/pathologist who verified it.
                                                </p>
                                            </div>

                                            <div className="flex flex-wrap gap-4">
                                                {(['single', 'dual'] as const).map((mode) => (
                                                    <label key={mode} className="inline-flex items-center gap-2 cursor-pointer">
                                                        <input
                                                            type="radio"
                                                            name="signatory_default_mode"
                                                            className="text-indigo-600 focus:ring-indigo-500 border-gray-300"
                                                            checked={data.signatory_rules.default_mode === mode}
                                                            onChange={() =>
                                                                setData('signatory_rules', {
                                                                    ...data.signatory_rules,
                                                                    default_mode: mode,
                                                                })
                                                            }
                                                        />
                                                        <span className="text-sm text-gray-700 dark:text-gray-300 capitalize">
                                                            {mode === 'single' ? 'Single signatory (default)' : 'Dual signatory (default)'}
                                                        </span>
                                                    </label>
                                                ))}
                                            </div>
                                            <InputError message={(errors as any)['signatory_rules.default_mode']} className="mt-1" />

                                            <div className="pt-3 border-t border-gray-200 dark:border-gray-700">
                                                <label className="inline-flex items-start gap-2 cursor-pointer">
                                                    <input
                                                        type="checkbox"
                                                        className="mt-1 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500"
                                                        checked={!!data.qc_block_verify_on_fail}
                                                        onChange={(e) => setData('qc_block_verify_on_fail', e.target.checked)}
                                                    />
                                                    <span>
                                                        <span className="block text-sm font-semibold text-gray-800 dark:text-gray-200">
                                                            Block patient result verify when QC fails today
                                                        </span>
                                                        <span className="block text-xs text-gray-500">
                                                            If enabled, verifying a test is blocked when that test has a failed IQC point for the current day.
                                                        </span>
                                                    </span>
                                                </label>

                                                <label className="inline-flex items-start gap-2 cursor-pointer pt-3 border-t border-gray-200 dark:border-gray-700 w-full">
                                                    <input
                                                        type="checkbox"
                                                        className="mt-1 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500"
                                                        checked={!!data.show_amended_indicator}
                                                        onChange={(e) => setData('show_amended_indicator', e.target.checked)}
                                                    />
                                                    <span>
                                                        <span className="block text-sm font-semibold text-gray-800 dark:text-gray-200">
                                                            Require amendment reason and show “Amended” on reports
                                                        </span>
                                                        <span className="block text-xs text-gray-500">
                                                            On (typical for high labs): staff must enter a reason when editing a verified/printed result, and reports show the Amended banner.
                                                            Off (typical for low labs): the reason field is hidden and the Amended banner is not shown. History snapshots are still saved either way.
                                                        </span>
                                                    </span>
                                                </label>
                                                <InputError message={(errors as any).qc_block_verify_on_fail} className="mt-1" />
                                                <InputError message={(errors as any).show_amended_indicator} className="mt-1" />
                                            </div>

                                            <div className="pt-2 border-t border-gray-200 dark:border-gray-700">
                                                <InputLabel htmlFor="signature_pad_image" value="Signature Pad Background Image" />
                                                <p className="text-xs text-gray-500 mb-2">
                                                    Used only for dual signatory reports. Single signatory shows the signature alone (no pad). If empty, the default lined pad is used for dual.
                                                </p>
                                                <input
                                                    type="file"
                                                    id="signature_pad_image"
                                                    name="signature_pad_image"
                                                    ref={signaturePadInputRef}
                                                    className="block w-full text-sm text-gray-500
                                                        file:mr-4 file:py-2 file:px-4
                                                        file:rounded-md file:border-0
                                                        file:text-sm file:font-semibold
                                                        file:bg-indigo-50 file:text-indigo-700
                                                        hover:file:bg-indigo-100 dark:file:bg-indigo-900 dark:file:text-indigo-300"
                                                    onChange={(e) => setData('signature_pad_image', e.target.files?.[0] ?? null)}
                                                    accept="image/png,image/jpeg,image/jpg,image/webp,image/gif"
                                                />
                                                {data.signature_pad_image && (
                                                    <p className="mt-1 text-xs text-indigo-600 dark:text-indigo-400">
                                                        Selected: {data.signature_pad_image.name}
                                                    </p>
                                                )}
                                                <InputError message={errors.signature_pad_image} className="mt-2" />
                                                {(signaturePadPreviewUrl || lab.signature_pad_url) && (
                                                    <div className="mt-2">
                                                        <p className="text-xs text-gray-400 mb-1">
                                                            {signaturePadPreviewUrl ? 'New Pad Preview:' : 'Current Pad:'}
                                                        </p>
                                                        <img
                                                            src={signaturePadPreviewUrl || lab.signature_pad_url}
                                                            alt="Signature pad"
                                                            className="h-20 object-contain border rounded bg-white"
                                                        />
                                                    </div>
                                                )}
                                            </div>

                                            <div className="flex justify-between items-center pt-2 border-t border-gray-200 dark:border-gray-700">
                                                <div>
                                                    <h4 className="text-xs font-semibold text-gray-700 dark:text-gray-300 uppercase tracking-wider">Department overrides</h4>
                                                    <p className="text-xs text-gray-500">Override the default for specific departments only.</p>
                                                </div>
                                                <button
                                                    type="button"
                                                    onClick={() =>
                                                        setData('signatory_rules', {
                                                            ...data.signatory_rules,
                                                            departments: [
                                                                ...data.signatory_rules.departments,
                                                                {
                                                                    name: departments[0]?.name || '',
                                                                    mode: data.signatory_rules.default_mode === 'dual' ? 'single' : 'dual',
                                                                },
                                                            ],
                                                        })
                                                    }
                                                    className="inline-flex items-center px-3 py-1.5 bg-indigo-600 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-indigo-700"
                                                >
                                                    <Plus className="w-3 h-3 mr-1" /> Add Department
                                                </button>
                                            </div>

                                            {data.signatory_rules.departments.length === 0 ? (
                                                <p className="text-sm text-gray-500 text-center py-2 italic">No overrides — all departments use the default mode.</p>
                                            ) : (
                                                <div className="space-y-3">
                                                    {data.signatory_rules.departments.map((rule, index) => (
                                                        <div
                                                            key={index}
                                                            className="flex flex-col sm:flex-row gap-3 items-start sm:items-center bg-white dark:bg-gray-800 p-3 rounded border border-gray-200 dark:border-gray-700"
                                                        >
                                                            <div className="flex-1 w-full">
                                                                <InputLabel value="Department" className="text-xs mb-1" />
                                                                {departments.length > 0 ? (
                                                                    <select
                                                                        className="mt-1 block w-full rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 text-sm"
                                                                        value={rule.name}
                                                                        onChange={(e) => {
                                                                            const next = [...data.signatory_rules.departments];
                                                                            next[index] = { ...next[index], name: e.target.value };
                                                                            setData('signatory_rules', { ...data.signatory_rules, departments: next });
                                                                        }}
                                                                        required
                                                                    >
                                                                        <option value="">Select department</option>
                                                                        {departments.map((d) => (
                                                                            <option key={d.id} value={d.name}>
                                                                                {d.name}
                                                                            </option>
                                                                        ))}
                                                                    </select>
                                                                ) : (
                                                                    <TextInput
                                                                        className="block w-full"
                                                                        value={rule.name}
                                                                        onChange={(e) => {
                                                                            const next = [...data.signatory_rules.departments];
                                                                            next[index] = { ...next[index], name: e.target.value };
                                                                            setData('signatory_rules', { ...data.signatory_rules, departments: next });
                                                                        }}
                                                                        required
                                                                        placeholder="e.g. Haematology"
                                                                    />
                                                                )}
                                                            </div>
                                                            <div className="w-full sm:w-40">
                                                                <InputLabel value="Mode" className="text-xs mb-1" />
                                                                <select
                                                                    className="mt-1 block w-full rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 text-sm"
                                                                    value={rule.mode}
                                                                    onChange={(e) => {
                                                                        const next = [...data.signatory_rules.departments];
                                                                        next[index] = {
                                                                            ...next[index],
                                                                            mode: e.target.value as 'single' | 'dual',
                                                                        };
                                                                        setData('signatory_rules', { ...data.signatory_rules, departments: next });
                                                                    }}
                                                                >
                                                                    <option value="single">Single</option>
                                                                    <option value="dual">Dual</option>
                                                                </select>
                                                            </div>
                                                            <div className="pt-1 sm:pt-6">
                                                                <button
                                                                    type="button"
                                                                    onClick={() => {
                                                                        const next = data.signatory_rules.departments.filter((_, i) => i !== index);
                                                                        setData('signatory_rules', { ...data.signatory_rules, departments: next });
                                                                    }}
                                                                    className="text-red-500 hover:text-red-700 p-2 rounded-full hover:bg-red-50 dark:hover:bg-red-900/20"
                                                                    title="Remove override"
                                                                >
                                                                    <Trash2 className="w-4 h-4" />
                                                                </button>
                                                            </div>
                                                        </div>
                                                    ))}
                                                </div>
                                            )}
                                        </div>

                                        {/* Signature Exclusion Rules */}
                                        <div className="p-4 bg-gray-50 dark:bg-gray-900/50 rounded-lg border border-gray-200 dark:border-gray-700">
                                            <div className="flex justify-between items-center mb-3">
                                                <div>
                                                    <h3 className="text-sm font-bold text-gray-800 dark:text-gray-200 uppercase tracking-widest mb-1">Signature Exclusion Rules</h3>
                                                    <p className="text-xs text-gray-500">Add departments where the "MED. LAB. SCIENTIST" text and signature should be hidden.</p>
                                                </div>
                                                <button
                                                    type="button"
                                                    onClick={() => setData('hidden_signature_departments', [...data.hidden_signature_departments, { name: '', hide_when_verified: false }])}
                                                    className="inline-flex items-center px-3 py-1.5 bg-indigo-600 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-indigo-700 active:bg-indigo-900 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 transition ease-in-out duration-150"
                                                >
                                                    <Plus className="w-3 h-3 mr-1" /> Add Rule
                                                </button>
                                            </div>

                                            {data.hidden_signature_departments.length === 0 ? (
                                                <p className="text-sm text-gray-500 text-center py-4 italic">No exclusion rules added. Signatures will appear for all departments.</p>
                                            ) : (
                                                <div className="space-y-4">
                                                    {data.hidden_signature_departments.map((dept, index) => (
                                                        <div key={index} className="flex flex-col sm:flex-row gap-4 items-start sm:items-center bg-white dark:bg-gray-800 p-3 rounded border border-gray-200 dark:border-gray-700">
                                                            <div className="flex-1">
                                                                <InputLabel value={`Department Name (e.g. Scan)`} className="text-xs mb-1" />
                                                                <TextInput
                                                                    type="text"
                                                                    className="block w-full"
                                                                    value={dept.name}
                                                                    onChange={(e) => {
                                                                        const newDeps = [...data.hidden_signature_departments];
                                                                        newDeps[index].name = e.target.value;
                                                                        setData('hidden_signature_departments', newDeps);
                                                                    }}
                                                                    required
                                                                    placeholder="e.g. Scan, X-ray"
                                                                />
                                                            </div>
                                                            <div className="flex-1 flex items-center h-full pt-1 sm:pt-6">
                                                                <label className="flex items-center">
                                                                    <input
                                                                        type="checkbox"
                                                                        className="rounded dark:bg-gray-900 border-gray-300 dark:border-gray-700 text-indigo-600 shadow-sm focus:ring-indigo-500 dark:focus:ring-indigo-600 dark:focus:ring-offset-gray-800"
                                                                        checked={dept.hide_when_verified}
                                                                        onChange={(e) => {
                                                                            const newDeps = [...data.hidden_signature_departments];
                                                                            newDeps[index].hide_when_verified = e.target.checked;
                                                                            setData('hidden_signature_departments', newDeps);
                                                                        }}
                                                                    />
                                                                    <span className="ms-2 text-xs text-gray-600 dark:text-gray-400">
                                                                        Keep hidden even when verified
                                                                    </span>
                                                                </label>
                                                            </div>
                                                            <div className="pt-1 sm:pt-6">
                                                                <button
                                                                    type="button"
                                                                    onClick={() => {
                                                                        const newDeps = data.hidden_signature_departments.filter((_, i) => i !== index);
                                                                        setData('hidden_signature_departments', newDeps);
                                                                    }}
                                                                    className="text-red-500 hover:text-red-700 p-2 rounded-full hover:bg-red-50 dark:hover:bg-red-900/20 transition-colors"
                                                                    title="Remove Rule"
                                                                >
                                                                    <Trash2 className="w-4 h-4" />
                                                                </button>
                                                            </div>
                                                        </div>
                                                    ))}
                                                </div>
                                            )}
                                        </div>
                                    </div>
                                )}

                                <div className="flex items-center gap-4 mt-8 pt-6 border-t border-gray-200 dark:border-gray-700">
                                    <PrimaryButton disabled={processing}>
                                        <Save className="w-4 h-4 mr-2" />
                                        Save Changes
                                    </PrimaryButton>

                                    <Transition
                                        show={recentlySuccessful}
                                        enter="transition ease-in-out"
                                        enterFrom="opacity-0"
                                        leave="transition ease-in-out"
                                        leaveTo="opacity-0"
                                    >
                                        <p className="text-sm text-gray-600 dark:text-gray-400">Saved Successfully.</p>
                                    </Transition>
                                </div>
                            </form>
                        </section>
                    </div>
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
