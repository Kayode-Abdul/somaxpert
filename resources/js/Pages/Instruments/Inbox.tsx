import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { PageProps } from '@/types';
import { hasPermission as userHasPermission } from '@/Utils/permissions';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import TextInput from '@/Components/TextInput';
import InputLabel from '@/Components/InputLabel';
import InputError from '@/Components/InputError';
import Pagination from '@/Components/Pagination';
import {
    CheckCircle,
    FolderOpen,
    Link2,
    Trash2,
    Upload,
    XCircle,
} from 'lucide-react';
import { FormEvent, useEffect, useMemo, useState } from 'react';

interface TestOption {
    id: number;
    test_name: string;
    test_code?: string | null;
}

interface TestMap {
    id: number;
    assay_code: string;
    subtest_key?: string | null;
    units_override?: string | null;
    test?: TestOption | null;
}

interface InstrumentRow {
    id: number;
    name: string;
    code?: string | null;
    protocol?: string | null;
    watch_folder?: string | null;
    processed_folder?: string | null;
    auto_promote?: boolean;
    is_active?: boolean;
    notes?: string | null;
    test_maps?: TestMap[];
}

interface StagingRow {
    id: number;
    sample_id?: string | null;
    order_number?: string | null;
    assay_code?: string | null;
    result_value: string;
    units?: string | null;
    match_status: string;
    status: string;
    instrument?: { id: number; name: string } | null;
    test?: TestOption | null;
    test_order?: {
        id: number;
        order_number?: string;
        patient?: { first_name?: string; last_name?: string } | null;
    } | null;
    message?: { filename?: string | null; source?: string | null } | null;
}

interface Paginated<T> {
    data: T[];
    links: any;
    meta?: any;
}

function matchBadge(status: string) {
    if (status === 'matched') return 'bg-green-100 text-green-800';
    if (status === 'ambiguous') return 'bg-amber-100 text-amber-900';
    return 'bg-slate-100 text-slate-700';
}

export default function Inbox({
    auth,
    pending,
    instruments,
    tests,
}: PageProps<{
    pending: Paginated<StagingRow>;
    instruments: InstrumentRow[];
    tests: TestOption[];
}>) {
    const flash = (usePage().props as any).flash || {};
    const user = auth.user as any;
    const canManage =
        userHasPermission(user, 'instruments.manage') || userHasPermission(user, 'qc.manage');
    const canEnter =
        canManage ||
        userHasPermission(user, 'instruments.inbox') ||
        userHasPermission(user, 'results.enter');

    const [selectedInstrumentId, setSelectedInstrumentId] = useState<number | ''>(
        instruments[0]?.id ?? '',
    );
    const selectedInstrument = useMemo(
        () => instruments.find((i) => i.id === selectedInstrumentId) || null,
        [instruments, selectedInstrumentId],
    );

    const uploadForm = useForm<{ instrument_id: string | number; file: File | null }>({
        instrument_id: instruments[0]?.id ?? '',
        file: null,
    });

    const mapForm = useForm({
        instrument_id: instruments[0]?.id ?? ('' as string | number),
        assay_code: '',
        test_id: '' as string | number,
        subtest_key: '',
        units_override: '',
    });

    const settingsForm = useForm({
        protocol: 'file',
        watch_folder: '',
        processed_folder: '',
        auto_promote: false,
        is_active: true,
        notes: '',
    });

    const loadInstrumentSettings = (inst: InstrumentRow | null) => {
        if (!inst) return;
        settingsForm.setData({
            protocol: inst.protocol || 'file',
            watch_folder: inst.watch_folder || '',
            processed_folder: inst.processed_folder || '',
            auto_promote: !!inst.auto_promote,
            is_active: inst.is_active !== false,
            notes: inst.notes || '',
        });
        mapForm.setData('instrument_id', inst.id);
        uploadForm.setData('instrument_id', inst.id);
    };

    const onSelectInstrument = (id: number) => {
        setSelectedInstrumentId(id);
        const inst = instruments.find((i) => i.id === id) || null;
        loadInstrumentSettings(inst);
    };

    useEffect(() => {
        if (instruments[0]) {
            loadInstrumentSettings(instruments[0]);
            setSelectedInstrumentId(instruments[0].id);
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    const submitUpload = (e: FormEvent) => {
        e.preventDefault();
        uploadForm.post(route('instruments.upload'), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => uploadForm.setData('file', null),
        });
    };

    const submitMap = (e: FormEvent) => {
        e.preventDefault();
        mapForm.post(route('instruments.maps.store'), {
            preserveScroll: true,
            onSuccess: () => {
                mapForm.setData({
                    ...mapForm.data,
                    assay_code: '',
                    test_id: '',
                    subtest_key: '',
                    units_override: '',
                });
            },
        });
    };

    const submitSettings = (e: FormEvent) => {
        e.preventDefault();
        if (!selectedInstrument) return;
        settingsForm.put(route('instruments.update', selectedInstrument.id), {
            preserveScroll: true,
        });
    };

    const promote = (id: number) => {
        const requireReason = auth.user?.lab?.show_amended_indicator !== false;
        let amend_reason = '';
        if (requireReason) {
            amend_reason = window.prompt('Amendment reason (required if the existing result is locked):') || '';
            if (!amend_reason.trim()) {
                window.alert('An amendment reason is required by your lab settings.');
                return;
            }
        }
        router.post(route('instruments.staging.promote', id), { amend_reason }, { preserveScroll: true });
    };

    const reject = (id: number) => {
        const reject_reason = window.prompt('Reject reason (optional):') || '';
        router.post(route('instruments.staging.reject', id), { reject_reason }, { preserveScroll: true });
    };

    return (
        <AuthenticatedLayout
            header={
                <h2 className="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">
                    Instrument Inbox
                </h2>
            }
        >
            <Head title="Instrument Inbox" />

            <div className="py-8">
                <div className="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">
                    {(flash.success || flash.error) && (
                        <div
                            className={`rounded-lg px-4 py-3 text-sm ${
                                flash.error
                                    ? 'bg-red-50 text-red-800 border border-red-200'
                                    : 'bg-green-50 text-green-800 border border-green-200'
                            }`}
                        >
                            {flash.error || flash.success}
                        </div>
                    )}

                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <p className="text-sm text-gray-600 dark:text-gray-400">
                            Import analyzer CSV/ASTM files, map assay codes, and promote matched results to orders.
                        </p>
                        <div className="flex flex-wrap gap-2">
                            {canEnter && (
                                <SecondaryButton
                                    type="button"
                                    onClick={() => router.post(route('instruments.scan'))}
                                >
                                    <FolderOpen className="h-4 w-4 mr-1" /> Scan watch folders
                                </SecondaryButton>
                            )}
                        </div>
                    </div>

                    {canEnter && (
                        <form
                            onSubmit={submitUpload}
                            className="bg-white dark:bg-gray-800 rounded-xl border dark:border-gray-700 p-5 shadow-sm space-y-3"
                        >
                            <h3 className="font-bold text-gray-900 dark:text-gray-100 flex items-center gap-2">
                                <Upload className="h-4 w-4 text-sky-500" /> Upload result file
                            </h3>
                            <div className="grid grid-cols-1 md:grid-cols-3 gap-3">
                                <div>
                                    <InputLabel value="Instrument" />
                                    <select
                                        className="mt-1 w-full rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-900 text-sm"
                                        value={uploadForm.data.instrument_id}
                                        onChange={(e) => {
                                            const id = Number(e.target.value);
                                            uploadForm.setData('instrument_id', id);
                                            onSelectInstrument(id);
                                        }}
                                    >
                                        {instruments.map((i) => (
                                            <option key={i.id} value={i.id}>
                                                {i.name}
                                            </option>
                                        ))}
                                    </select>
                                </div>
                                <div className="md:col-span-2">
                                    <InputLabel value="File (CSV / TXT / ASTM)" />
                                    <input
                                        type="file"
                                        className="mt-1 block w-full text-sm"
                                        onChange={(e) =>
                                            uploadForm.setData('file', e.target.files?.[0] || null)
                                        }
                                    />
                                    <InputError message={uploadForm.errors.file} />
                                </div>
                            </div>
                            <PrimaryButton disabled={uploadForm.processing || !uploadForm.data.file}>
                                Import into inbox
                            </PrimaryButton>
                        </form>
                    )}

                    <div className="bg-white dark:bg-gray-800 rounded-xl border dark:border-gray-700 p-5 shadow-sm">
                        <h3 className="font-bold text-gray-900 dark:text-gray-100 mb-3">Pending results</h3>
                        <div className="overflow-x-auto">
                            <table className="min-w-full text-sm">
                                <thead>
                                    <tr className="text-left text-xs uppercase text-gray-500 border-b dark:border-gray-700">
                                        <th className="py-2 pr-3">Sample / Order</th>
                                        <th className="py-2 pr-3">Assay</th>
                                        <th className="py-2 pr-3">Value</th>
                                        <th className="py-2 pr-3">Match</th>
                                        <th className="py-2 pr-3">Patient</th>
                                        <th className="py-2">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {pending.data.length === 0 && (
                                        <tr>
                                            <td colSpan={6} className="py-8 text-center text-gray-500">
                                                No pending instrument results.
                                            </td>
                                        </tr>
                                    )}
                                    {pending.data.map((row) => (
                                        <tr key={row.id} className="border-b dark:border-gray-700/60">
                                            <td className="py-2.5 pr-3">
                                                <div className="font-medium text-gray-900 dark:text-gray-100">
                                                    {row.sample_id || '—'}
                                                </div>
                                                <div className="text-xs text-gray-500">
                                                    {row.order_number || row.test_order?.order_number || '—'}
                                                    {row.message?.filename ? ` · ${row.message.filename}` : ''}
                                                </div>
                                            </td>
                                            <td className="py-2.5 pr-3">
                                                <div>{row.assay_code || '—'}</div>
                                                <div className="text-xs text-gray-500">
                                                    {row.test?.test_name || 'unmapped'}
                                                </div>
                                            </td>
                                            <td className="py-2.5 pr-3">
                                                {row.result_value}
                                                {row.units ? ` ${row.units}` : ''}
                                            </td>
                                            <td className="py-2.5 pr-3">
                                                <span
                                                    className={`inline-flex rounded-full px-2 py-0.5 text-xs font-semibold ${matchBadge(
                                                        row.match_status,
                                                    )}`}
                                                >
                                                    {row.match_status}
                                                </span>
                                            </td>
                                            <td className="py-2.5 pr-3">
                                                {row.test_order?.patient
                                                    ? `${row.test_order.patient.first_name || ''} ${row.test_order.patient.last_name || ''}`.trim()
                                                    : '—'}
                                            </td>
                                            <td className="py-2.5">
                                                {canEnter && (
                                                    <div className="flex gap-2">
                                                        <button
                                                            type="button"
                                                            onClick={() => promote(row.id)}
                                                            className="inline-flex items-center gap-1 text-green-700 hover:underline"
                                                            title="Promote"
                                                        >
                                                            <CheckCircle className="h-4 w-4" /> Promote
                                                        </button>
                                                        <button
                                                            type="button"
                                                            onClick={() => reject(row.id)}
                                                            className="inline-flex items-center gap-1 text-red-600 hover:underline"
                                                            title="Reject"
                                                        >
                                                            <XCircle className="h-4 w-4" /> Reject
                                                        </button>
                                                    </div>
                                                )}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                        <div className="mt-4">
                            <Pagination links={pending.links} />
                        </div>
                    </div>

                    {canManage && (
                        <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
                            <div className="bg-white dark:bg-gray-800 rounded-xl border dark:border-gray-700 p-5 shadow-sm space-y-4">
                                <h3 className="font-bold text-gray-900 dark:text-gray-100">Instrument settings</h3>
                                <div>
                                    <InputLabel value="Select instrument" />
                                    <select
                                        className="mt-1 w-full rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-900 text-sm"
                                        value={selectedInstrumentId}
                                        onChange={(e) => onSelectInstrument(Number(e.target.value))}
                                    >
                                        {instruments.map((i) => (
                                            <option key={i.id} value={i.id}>
                                                {i.name}
                                                {i.code ? ` (${i.code})` : ''}
                                            </option>
                                        ))}
                                    </select>
                                </div>
                                {selectedInstrument && (
                                    <form onSubmit={submitSettings} className="space-y-3">
                                        <div>
                                            <InputLabel value="Protocol" />
                                            <select
                                                className="mt-1 w-full rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-900 text-sm"
                                                value={settingsForm.data.protocol}
                                                onChange={(e) =>
                                                    settingsForm.setData('protocol', e.target.value)
                                                }
                                            >
                                                <option value="file">File / CSV</option>
                                                <option value="csv">CSV</option>
                                                <option value="astm">ASTM-like</option>
                                                <option value="hl7">HL7 (basic)</option>
                                            </select>
                                        </div>
                                        <div>
                                            <InputLabel value="Watch folder (desktop)" />
                                            <TextInput
                                                className="mt-1 w-full"
                                                value={settingsForm.data.watch_folder}
                                                onChange={(e) =>
                                                    settingsForm.setData('watch_folder', e.target.value)
                                                }
                                                placeholder="C:\Analyzer\Export"
                                            />
                                        </div>
                                        <div>
                                            <InputLabel value="Processed folder" />
                                            <TextInput
                                                className="mt-1 w-full"
                                                value={settingsForm.data.processed_folder}
                                                onChange={(e) =>
                                                    settingsForm.setData('processed_folder', e.target.value)
                                                }
                                                placeholder="Optional — defaults to watch/processed"
                                            />
                                        </div>
                                        <label className="flex items-center gap-2 text-sm">
                                            <input
                                                type="checkbox"
                                                checked={settingsForm.data.auto_promote}
                                                onChange={(e) =>
                                                    settingsForm.setData('auto_promote', e.target.checked)
                                                }
                                            />
                                            Auto-promote matched results
                                        </label>
                                        <label className="flex items-center gap-2 text-sm">
                                            <input
                                                type="checkbox"
                                                checked={settingsForm.data.is_active}
                                                onChange={(e) =>
                                                    settingsForm.setData('is_active', e.target.checked)
                                                }
                                            />
                                            Active
                                        </label>
                                        <div>
                                            <InputLabel value="Notes" />
                                            <textarea
                                                className="mt-1 w-full rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-900 text-sm"
                                                rows={2}
                                                value={settingsForm.data.notes}
                                                onChange={(e) =>
                                                    settingsForm.setData('notes', e.target.value)
                                                }
                                            />
                                        </div>
                                        <PrimaryButton disabled={settingsForm.processing}>
                                            Save settings
                                        </PrimaryButton>
                                    </form>
                                )}
                            </div>

                            <div className="bg-white dark:bg-gray-800 rounded-xl border dark:border-gray-700 p-5 shadow-sm space-y-4">
                                <h3 className="font-bold text-gray-900 dark:text-gray-100 flex items-center gap-2">
                                    <Link2 className="h-4 w-4 text-indigo-500" /> Assay maps
                                </h3>
                                <form onSubmit={submitMap} className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                    <div className="sm:col-span-2">
                                        <InputLabel value="Instrument" />
                                        <select
                                            className="mt-1 w-full rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-900 text-sm"
                                            value={mapForm.data.instrument_id}
                                            onChange={(e) => {
                                                const id = Number(e.target.value);
                                                mapForm.setData('instrument_id', id);
                                                onSelectInstrument(id);
                                            }}
                                        >
                                            {instruments.map((i) => (
                                                <option key={i.id} value={i.id}>
                                                    {i.name}
                                                </option>
                                            ))}
                                        </select>
                                    </div>
                                    <div>
                                        <InputLabel value="Assay code" />
                                        <TextInput
                                            className="mt-1 w-full"
                                            value={mapForm.data.assay_code}
                                            onChange={(e) =>
                                                mapForm.setData('assay_code', e.target.value)
                                            }
                                            required
                                        />
                                        <InputError message={mapForm.errors.assay_code} />
                                    </div>
                                    <div>
                                        <InputLabel value="LIMS test" />
                                        <select
                                            className="mt-1 w-full rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-900 text-sm"
                                            value={mapForm.data.test_id}
                                            onChange={(e) =>
                                                mapForm.setData('test_id', Number(e.target.value))
                                            }
                                            required
                                        >
                                            <option value="">Select test…</option>
                                            {tests.map((t) => (
                                                <option key={t.id} value={t.id}>
                                                    {t.test_name}
                                                    {t.test_code ? ` (${t.test_code})` : ''}
                                                </option>
                                            ))}
                                        </select>
                                        <InputError message={mapForm.errors.test_id} />
                                    </div>
                                    <div>
                                        <InputLabel value="Subtest key (optional)" />
                                        <TextInput
                                            className="mt-1 w-full"
                                            value={mapForm.data.subtest_key}
                                            onChange={(e) =>
                                                mapForm.setData('subtest_key', e.target.value)
                                            }
                                        />
                                    </div>
                                    <div>
                                        <InputLabel value="Units override" />
                                        <TextInput
                                            className="mt-1 w-full"
                                            value={mapForm.data.units_override}
                                            onChange={(e) =>
                                                mapForm.setData('units_override', e.target.value)
                                            }
                                        />
                                    </div>
                                    <div className="sm:col-span-2">
                                        <PrimaryButton disabled={mapForm.processing}>Save map</PrimaryButton>
                                    </div>
                                </form>

                                <div className="border-t dark:border-gray-700 pt-3 space-y-2">
                                    {(selectedInstrument?.test_maps || []).length === 0 && (
                                        <p className="text-sm text-gray-500">No assay maps for this instrument.</p>
                                    )}
                                    {(selectedInstrument?.test_maps || []).map((m) => (
                                        <div
                                            key={m.id}
                                            className="flex items-center justify-between gap-2 text-sm rounded-md bg-slate-50 dark:bg-gray-900/50 px-3 py-2"
                                        >
                                            <div>
                                                <span className="font-semibold">{m.assay_code}</span>
                                                <span className="text-gray-500"> → {m.test?.test_name || m.id}</span>
                                                {m.subtest_key ? (
                                                    <span className="text-xs text-gray-400"> · {m.subtest_key}</span>
                                                ) : null}
                                            </div>
                                            <button
                                                type="button"
                                                className="text-red-600 hover:text-red-800"
                                                onClick={() =>
                                                    router.delete(route('instruments.maps.destroy', m.id), {
                                                        preserveScroll: true,
                                                    })
                                                }
                                            >
                                                <Trash2 className="h-4 w-4" />
                                            </button>
                                        </div>
                                    ))}
                                </div>
                            </div>
                        </div>
                    )}
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
