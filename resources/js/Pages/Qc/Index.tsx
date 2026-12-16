import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { PageProps } from '@/types';
import { hasPermission as userHasPermission } from '@/Utils/permissions';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import Modal from '@/Components/Modal';
import TextInput from '@/Components/TextInput';
import InputLabel from '@/Components/InputLabel';
import InputError from '@/Components/InputError';
import Pagination from '@/Components/Pagination';
import {
    Activity,
    AlertTriangle,
    Beaker,
    CheckCircle,
    FlaskConical,
    Plus,
    Settings2,
} from 'lucide-react';
import { FormEvent, useMemo, useState } from 'react';

interface Instrument {
    id: number;
    name: string;
    code?: string | null;
    department?: string | null;
    is_active?: boolean;
}

interface TestOption {
    id: number;
    test_name: string;
    test_code?: string;
    department?: string | null;
}

interface QcLot {
    id: number;
    lot_number: string;
    expires_at?: string | null;
    mean?: string | number | null;
    sd?: string | number | null;
    min_value?: string | number | null;
    max_value?: string | number | null;
    material?: {
        id: number;
        name: string;
        level: string;
        test?: { id: number; test_name: string };
    };
}

interface QcMaterial {
    id: number;
    name: string;
    level: string;
    test_id: number;
    test?: TestOption;
    lots?: QcLot[];
}

interface ChartPoint {
    id: number;
    value: number;
    z: number | null;
    status: string;
    flags: string[];
    run_at?: string | null;
}

interface QcRunRow {
    id: number;
    run_at: string;
    status: string;
    notes?: string | null;
    westgard_summary?: { flags?: string[]; failed?: number; warned?: number } | null;
    instrument?: Instrument | null;
    performer?: { first_name: string; last_name: string } | null;
    results?: Array<{
        id: number;
        measured_value: string | number;
        rule_status: string;
        flags?: string[];
        lot?: QcLot;
    }>;
}

function statusBadge(status: string) {
    if (status === 'rejected' || status === 'fail') {
        return 'bg-red-100 text-red-800';
    }
    if (status === 'warning' || status === 'warn') {
        return 'bg-amber-100 text-amber-900';
    }
    return 'bg-green-100 text-green-800';
}

function LeveyJenningsChart({
    points,
    mean,
    sd,
}: {
    points: ChartPoint[];
    mean?: number | null;
    sd?: number | null;
}) {
    const width = 640;
    const height = 220;
    const pad = 28;

    const values = points.map((p) => p.value);
    const m = mean ?? (values.length ? values.reduce((a, b) => a + b, 0) / values.length : 0);
    const s = sd && sd > 0 ? sd : 1;
    const yMin = m - 4 * s;
    const yMax = m + 4 * s;

    const x = (i: number) =>
        pad + (points.length <= 1 ? (width - pad * 2) / 2 : (i / (points.length - 1)) * (width - pad * 2));
    const y = (v: number) => {
        const t = (v - yMin) / (yMax - yMin || 1);
        return height - pad - t * (height - pad * 2);
    };

    const line = (level: number, stroke: string, dash?: string) => (
        <line
            key={`l-${level}-${stroke}`}
            x1={pad}
            x2={width - pad}
            y1={y(m + level * s)}
            y2={y(m + level * s)}
            stroke={stroke}
            strokeWidth={1}
            strokeDasharray={dash}
        />
    );

    const path = points
        .map((p, i) => `${i === 0 ? 'M' : 'L'} ${x(i)} ${y(p.value)}`)
        .join(' ');

    if (!points.length) {
        return (
            <div className="flex h-56 items-center justify-center rounded border border-dashed border-slate-300 text-sm text-slate-500">
                No QC points yet for this lot. Enter a run to start the chart.
            </div>
        );
    }

    return (
        <svg viewBox={`0 0 ${width} ${height}`} className="w-full h-56 bg-white rounded border border-slate-200">
            {line(0, '#64748b')}
            {line(2, '#f59e0b', '4 3')}
            {line(-2, '#f59e0b', '4 3')}
            {line(3, '#dc2626', '2 2')}
            {line(-3, '#dc2626', '2 2')}
            <path d={path} fill="none" stroke="#4f46e5" strokeWidth={2} />
            {points.map((p, i) => (
                <circle
                    key={p.id}
                    cx={x(i)}
                    cy={y(p.value)}
                    r={4}
                    fill={p.status === 'fail' ? '#dc2626' : p.status === 'warn' ? '#d97706' : '#16a34a'}
                />
            ))}
            <text x={pad} y={14} className="fill-slate-500" fontSize="10">
                +3s / +2s / mean / −2s / −3s
            </text>
        </svg>
    );
}

export default function Index({
    auth,
    runs,
    instruments,
    materials,
    lots,
    tests,
    chartLotId,
    chartLot,
    chartPoints,
    failedToday,
    qcBlockVerifyOnFail,
}: PageProps<{
    runs: { data: QcRunRow[]; links: any[]; total?: number };
    instruments: Instrument[];
    materials: QcMaterial[];
    lots: QcLot[];
    tests: TestOption[];
    chartLotId?: number | null;
    chartLot?: QcLot | null;
    chartPoints: ChartPoint[];
    failedToday: number;
    qcBlockVerifyOnFail?: boolean;
}>) {
    const canManage =
        userHasPermission(auth.user, 'qc.manage');
    const canEnter =
        canManage || userHasPermission(auth.user, 'qc.enter');

    const [showInstrument, setShowInstrument] = useState(false);
    const [showMaterial, setShowMaterial] = useState(false);
    const [showLot, setShowLot] = useState(false);
    const [showRun, setShowRun] = useState(false);

    const instrumentForm = useForm({
        name: '',
        code: '',
        department: '',
        notes: '',
    });
    const materialForm = useForm({
        test_id: '' as string | number,
        name: '',
        level: 'L1',
        analyte_name: '',
    });
    const lotForm = useForm({
        qc_material_id: '' as string | number,
        lot_number: '',
        expires_at: '',
        mean: '',
        sd: '',
        min_value: '',
        max_value: '',
    });
    const runForm = useForm({
        instrument_id: '' as string | number,
        notes: '',
        results: [{ qc_lot_id: '', measured_value: '', comment: '' }] as Array<{
            qc_lot_id: string | number;
            measured_value: string | number;
            comment: string;
        }>,
    });

    const mean = chartLot?.mean != null ? Number(chartLot.mean) : null;
    const sd = chartLot?.sd != null ? Number(chartLot.sd) : null;

    const selectedChartLot = useMemo(
        () => lots.find((l) => l.id === chartLotId) || chartLot || null,
        [lots, chartLotId, chartLot],
    );

    const submitInstrument = (e: FormEvent) => {
        e.preventDefault();
        instrumentForm.post(route('qc.instruments.store'), {
            preserveScroll: true,
            onSuccess: () => {
                setShowInstrument(false);
                instrumentForm.reset();
            },
        });
    };

    const submitMaterial = (e: FormEvent) => {
        e.preventDefault();
        materialForm.post(route('qc.materials.store'), {
            preserveScroll: true,
            onSuccess: () => {
                setShowMaterial(false);
                materialForm.reset();
                materialForm.setData('level', 'L1');
            },
        });
    };

    const submitLot = (e: FormEvent) => {
        e.preventDefault();
        lotForm.post(route('qc.lots.store'), {
            preserveScroll: true,
            onSuccess: () => {
                setShowLot(false);
                lotForm.reset();
            },
        });
    };

    const submitRun = (e: FormEvent) => {
        e.preventDefault();
        runForm.post(route('qc.runs.store'), {
            preserveScroll: true,
            onSuccess: () => {
                setShowRun(false);
                runForm.reset();
                runForm.setData('results', [{ qc_lot_id: '', measured_value: '', comment: '' }]);
            },
        });
    };

    return (
        <AuthenticatedLayout
            header={<h2 className="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">Internal Quality Control</h2>}
        >
            <Head title="Quality Control" />

            <div className="py-8">
                <div className="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <div className="flex flex-wrap gap-2">
                            {failedToday > 0 ? (
                                <span className="inline-flex items-center gap-1.5 rounded-full bg-red-600 px-3 py-1 text-xs font-bold uppercase text-white">
                                    <AlertTriangle className="h-3.5 w-3.5" /> {failedToday} Failed QC today
                                </span>
                            ) : (
                                <span className="inline-flex items-center gap-1.5 rounded-full bg-green-100 px-3 py-1 text-xs font-bold uppercase text-green-800">
                                    <CheckCircle className="h-3.5 w-3.5" /> No QC fails today
                                </span>
                            )}
                            {qcBlockVerifyOnFail && (
                                <span className="inline-flex items-center gap-1.5 rounded-full bg-slate-800 px-3 py-1 text-xs font-bold uppercase text-white">
                                    Verify gate ON
                                </span>
                            )}
                        </div>
                        <div className="flex flex-wrap gap-2">
                            {canManage && (
                                <>
                                    <SecondaryButton type="button" onClick={() => setShowInstrument(true)}>
                                        <Settings2 className="h-4 w-4 mr-1" /> Instrument
                                    </SecondaryButton>
                                    <SecondaryButton type="button" onClick={() => setShowMaterial(true)}>
                                        <Beaker className="h-4 w-4 mr-1" /> Material
                                    </SecondaryButton>
                                    <SecondaryButton type="button" onClick={() => setShowLot(true)}>
                                        <FlaskConical className="h-4 w-4 mr-1" /> Lot
                                    </SecondaryButton>
                                </>
                            )}
                            {canEnter && (
                                <PrimaryButton type="button" onClick={() => setShowRun(true)}>
                                    <Plus className="h-4 w-4 mr-1" /> Enter QC Run
                                </PrimaryButton>
                            )}
                        </div>
                    </div>

                    <div className="grid grid-cols-1 lg:grid-cols-5 gap-6">
                        <div className="lg:col-span-3 bg-white dark:bg-gray-800 rounded-xl border dark:border-gray-700 p-5 shadow-sm space-y-3">
                            <div className="flex flex-wrap items-center justify-between gap-3">
                                <h3 className="font-bold text-gray-900 dark:text-gray-100 flex items-center gap-2">
                                    <Activity className="h-4 w-4 text-indigo-500" /> Levey–Jennings
                                </h3>
                                <select
                                    className="rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-900 text-sm"
                                    value={chartLotId || ''}
                                    onChange={(e) =>
                                        router.get(
                                            route('qc.index'),
                                            { chart_lot_id: e.target.value || undefined },
                                            { preserveState: true, preserveScroll: true },
                                        )
                                    }
                                >
                                    <option value="">Select lot…</option>
                                    {lots.map((lot) => (
                                        <option key={lot.id} value={lot.id}>
                                            {lot.material?.test?.test_name || 'Test'} · {lot.material?.level} · Lot {lot.lot_number}
                                        </option>
                                    ))}
                                </select>
                            </div>
                            {selectedChartLot && (
                                <p className="text-xs text-slate-500">
                                    Mean {selectedChartLot.mean ?? '—'} · SD {selectedChartLot.sd ?? '—'}
                                    {selectedChartLot.expires_at ? ` · Exp ${selectedChartLot.expires_at}` : ''}
                                </p>
                            )}
                            <LeveyJenningsChart points={chartPoints || []} mean={mean} sd={sd} />
                            <p className="text-[11px] text-slate-500">
                                Rules applied: 1<sub>2s</sub> warn, 1<sub>3s</sub> / 2<sub>2s</sub> / R<sub>4s</sub> reject (or min/max range if mean/SD not set).
                            </p>
                        </div>

                        <div className="lg:col-span-2 bg-white dark:bg-gray-800 rounded-xl border dark:border-gray-700 p-5 shadow-sm space-y-4">
                            <h3 className="font-bold text-gray-900 dark:text-gray-100">Setup snapshot</h3>
                            <div className="grid grid-cols-3 gap-3 text-center">
                                <div className="rounded-lg bg-slate-50 dark:bg-gray-900 p-3">
                                    <div className="text-2xl font-black text-indigo-600">{instruments.length}</div>
                                    <div className="text-[10px] uppercase font-bold text-slate-500">Instruments</div>
                                </div>
                                <div className="rounded-lg bg-slate-50 dark:bg-gray-900 p-3">
                                    <div className="text-2xl font-black text-indigo-600">{materials.length}</div>
                                    <div className="text-[10px] uppercase font-bold text-slate-500">Materials</div>
                                </div>
                                <div className="rounded-lg bg-slate-50 dark:bg-gray-900 p-3">
                                    <div className="text-2xl font-black text-indigo-600">{lots.length}</div>
                                    <div className="text-[10px] uppercase font-bold text-slate-500">Active lots</div>
                                </div>
                            </div>
                            <div className="space-y-2 max-h-56 overflow-y-auto text-sm">
                                {lots.slice(0, 8).map((lot) => (
                                    <div key={lot.id} className="flex justify-between gap-2 border-b border-slate-100 dark:border-slate-700 pb-1">
                                        <span>
                                            <span className="font-semibold">{lot.material?.name}</span>
                                            <span className="text-slate-500"> · {lot.material?.level} · {lot.lot_number}</span>
                                        </span>
                                        <span className="text-xs text-slate-400">{lot.material?.test?.test_name}</span>
                                    </div>
                                ))}
                                {!lots.length && <p className="text-slate-500 text-sm italic">No active lots yet.</p>}
                            </div>
                            <Link href={route('lab.settings.edit')} className="text-xs font-semibold text-indigo-600 hover:underline">
                                Lab setting: block verify on QC fail
                            </Link>
                        </div>
                    </div>

                    <div className="bg-white dark:bg-gray-800 rounded-xl border dark:border-gray-700 shadow-sm overflow-hidden">
                        <div className="px-5 py-4 border-b dark:border-gray-700 font-bold text-gray-900 dark:text-gray-100">
                            Recent QC Runs
                        </div>
                        <div className="divide-y dark:divide-gray-700">
                            {runs.data.map((run) => (
                                <div key={run.id} className="p-5 space-y-2">
                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                        <div className="text-sm">
                                            <span className="font-bold text-gray-900 dark:text-gray-100">
                                                {new Date(run.run_at).toLocaleString()}
                                            </span>
                                            <span className="text-slate-500">
                                                {' '}
                                                · {run.instrument?.name || 'No instrument'} ·{' '}
                                                {run.performer
                                                    ? `${run.performer.first_name} ${run.performer.last_name}`
                                                    : 'Unknown'}
                                            </span>
                                        </div>
                                        <span className={`text-[10px] font-black uppercase px-2 py-1 rounded ${statusBadge(run.status)}`}>
                                            {run.status}
                                        </span>
                                    </div>
                                    <div className="grid grid-cols-1 md:grid-cols-2 gap-2 text-sm">
                                        {(run.results || []).map((r) => (
                                            <div key={r.id} className="rounded border border-slate-200 dark:border-slate-700 px-3 py-2 flex justify-between gap-2">
                                                <span>
                                                    {r.lot?.material?.test?.test_name || 'Test'} · {r.lot?.material?.level} · Lot {r.lot?.lot_number}
                                                </span>
                                                <span className={`font-bold ${r.rule_status === 'fail' ? 'text-red-600' : r.rule_status === 'warn' ? 'text-amber-600' : 'text-green-700'}`}>
                                                    {r.measured_value}
                                                    {r.flags?.length ? ` (${r.flags.join(', ')})` : ''}
                                                </span>
                                            </div>
                                        ))}
                                    </div>
                                </div>
                            ))}
                            {!runs.data.length && (
                                <div className="p-8 text-center text-slate-500 text-sm">No QC runs yet.</div>
                            )}
                        </div>
                        <div className="p-4 border-t dark:border-gray-700">
                            <Pagination links={runs.links} />
                        </div>
                    </div>
                </div>
            </div>

            {/* Instrument modal */}
            <Modal show={showInstrument} onClose={() => setShowInstrument(false)}>
                <form onSubmit={submitInstrument} className="p-6 space-y-4">
                    <h2 className="text-lg font-bold">Add Instrument</h2>
                    <div>
                        <InputLabel value="Name" />
                        <TextInput className="mt-1 w-full" value={instrumentForm.data.name} onChange={(e) => instrumentForm.setData('name', e.target.value)} required />
                        <InputError message={instrumentForm.errors.name} className="mt-1" />
                    </div>
                    <div className="grid grid-cols-2 gap-3">
                        <div>
                            <InputLabel value="Code" />
                            <TextInput className="mt-1 w-full" value={instrumentForm.data.code} onChange={(e) => instrumentForm.setData('code', e.target.value)} />
                        </div>
                        <div>
                            <InputLabel value="Department" />
                            <TextInput className="mt-1 w-full" value={instrumentForm.data.department} onChange={(e) => instrumentForm.setData('department', e.target.value)} />
                        </div>
                    </div>
                    <div className="flex justify-end gap-2">
                        <SecondaryButton type="button" onClick={() => setShowInstrument(false)}>Cancel</SecondaryButton>
                        <PrimaryButton disabled={instrumentForm.processing}>Save</PrimaryButton>
                    </div>
                </form>
            </Modal>

            {/* Material modal */}
            <Modal show={showMaterial} onClose={() => setShowMaterial(false)}>
                <form onSubmit={submitMaterial} className="p-6 space-y-4">
                    <h2 className="text-lg font-bold">Add QC Material</h2>
                    <div>
                        <InputLabel value="Linked Test" />
                        <select
                            className="mt-1 w-full rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-900"
                            value={materialForm.data.test_id}
                            onChange={(e) => materialForm.setData('test_id', e.target.value)}
                            required
                        >
                            <option value="">Select test…</option>
                            {tests.map((t) => (
                                <option key={t.id} value={t.id}>{t.test_name}</option>
                            ))}
                        </select>
                        <InputError message={materialForm.errors.test_id} className="mt-1" />
                    </div>
                    <div className="grid grid-cols-2 gap-3">
                        <div>
                            <InputLabel value="Material Name" />
                            <TextInput className="mt-1 w-full" value={materialForm.data.name} onChange={(e) => materialForm.setData('name', e.target.value)} required />
                        </div>
                        <div>
                            <InputLabel value="Level" />
                            <select
                                className="mt-1 w-full rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-900"
                                value={materialForm.data.level}
                                onChange={(e) => materialForm.setData('level', e.target.value)}
                            >
                                <option value="L1">L1</option>
                                <option value="L2">L2</option>
                                <option value="L3">L3</option>
                            </select>
                        </div>
                    </div>
                    <div className="flex justify-end gap-2">
                        <SecondaryButton type="button" onClick={() => setShowMaterial(false)}>Cancel</SecondaryButton>
                        <PrimaryButton disabled={materialForm.processing}>Save</PrimaryButton>
                    </div>
                </form>
            </Modal>

            {/* Lot modal */}
            <Modal show={showLot} onClose={() => setShowLot(false)}>
                <form onSubmit={submitLot} className="p-6 space-y-4">
                    <h2 className="text-lg font-bold">Add QC Lot</h2>
                    <div>
                        <InputLabel value="Material" />
                        <select
                            className="mt-1 w-full rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-900"
                            value={lotForm.data.qc_material_id}
                            onChange={(e) => lotForm.setData('qc_material_id', e.target.value)}
                            required
                        >
                            <option value="">Select material…</option>
                            {materials.map((m) => (
                                <option key={m.id} value={m.id}>
                                    {m.name} · {m.level} · {m.test?.test_name}
                                </option>
                            ))}
                        </select>
                        <InputError message={lotForm.errors.qc_material_id} className="mt-1" />
                    </div>
                    <div className="grid grid-cols-2 gap-3">
                        <div>
                            <InputLabel value="Lot Number" />
                            <TextInput className="mt-1 w-full" value={lotForm.data.lot_number} onChange={(e) => lotForm.setData('lot_number', e.target.value)} required />
                        </div>
                        <div>
                            <InputLabel value="Expires" />
                            <TextInput type="date" className="mt-1 w-full" value={lotForm.data.expires_at} onChange={(e) => lotForm.setData('expires_at', e.target.value)} />
                        </div>
                    </div>
                    <div className="grid grid-cols-2 gap-3">
                        <div>
                            <InputLabel value="Mean" />
                            <TextInput type="number" step="any" className="mt-1 w-full" value={lotForm.data.mean} onChange={(e) => lotForm.setData('mean', e.target.value)} />
                        </div>
                        <div>
                            <InputLabel value="SD" />
                            <TextInput type="number" step="any" className="mt-1 w-full" value={lotForm.data.sd} onChange={(e) => lotForm.setData('sd', e.target.value)} />
                        </div>
                    </div>
                    <div className="grid grid-cols-2 gap-3">
                        <div>
                            <InputLabel value="Min (optional)" />
                            <TextInput type="number" step="any" className="mt-1 w-full" value={lotForm.data.min_value} onChange={(e) => lotForm.setData('min_value', e.target.value)} />
                        </div>
                        <div>
                            <InputLabel value="Max (optional)" />
                            <TextInput type="number" step="any" className="mt-1 w-full" value={lotForm.data.max_value} onChange={(e) => lotForm.setData('max_value', e.target.value)} />
                        </div>
                    </div>
                    <div className="flex justify-end gap-2">
                        <SecondaryButton type="button" onClick={() => setShowLot(false)}>Cancel</SecondaryButton>
                        <PrimaryButton disabled={lotForm.processing}>Save</PrimaryButton>
                    </div>
                </form>
            </Modal>

            {/* Run modal */}
            <Modal show={showRun} onClose={() => setShowRun(false)} maxWidth="lg">
                <form onSubmit={submitRun} className="p-6 space-y-4">
                    <h2 className="text-lg font-bold">Enter QC Run</h2>
                    <div>
                        <InputLabel value="Instrument (optional)" />
                        <select
                            className="mt-1 w-full rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-900"
                            value={runForm.data.instrument_id}
                            onChange={(e) => runForm.setData('instrument_id', e.target.value)}
                        >
                            <option value="">None</option>
                            {instruments.filter((i) => i.is_active !== false).map((i) => (
                                <option key={i.id} value={i.id}>{i.name}{i.code ? ` (${i.code})` : ''}</option>
                            ))}
                        </select>
                    </div>

                    <div className="space-y-3">
                        {runForm.data.results.map((row, idx) => (
                            <div key={idx} className="grid grid-cols-1 md:grid-cols-3 gap-3 rounded-lg border border-slate-200 dark:border-slate-700 p-3">
                                <div className="md:col-span-2">
                                    <InputLabel value="Lot" />
                                    <select
                                        className="mt-1 w-full rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-900"
                                        value={row.qc_lot_id}
                                        onChange={(e) => {
                                            const next = [...runForm.data.results];
                                            next[idx] = { ...next[idx], qc_lot_id: e.target.value };
                                            runForm.setData('results', next);
                                        }}
                                        required
                                    >
                                        <option value="">Select lot…</option>
                                        {lots.map((lot) => (
                                            <option key={lot.id} value={lot.id}>
                                                {lot.material?.test?.test_name} · {lot.material?.level} · {lot.lot_number}
                                            </option>
                                        ))}
                                    </select>
                                </div>
                                <div>
                                    <InputLabel value="Measured Value" />
                                    <TextInput
                                        type="number"
                                        step="any"
                                        className="mt-1 w-full"
                                        value={row.measured_value}
                                        onChange={(e) => {
                                            const next = [...runForm.data.results];
                                            next[idx] = { ...next[idx], measured_value: e.target.value };
                                            runForm.setData('results', next);
                                        }}
                                        required
                                    />
                                </div>
                            </div>
                        ))}
                        <button
                            type="button"
                            className="text-xs font-bold text-indigo-600"
                            onClick={() =>
                                runForm.setData('results', [
                                    ...runForm.data.results,
                                    { qc_lot_id: '', measured_value: '', comment: '' },
                                ])
                            }
                        >
                            + Add another level/lot
                        </button>
                    </div>

                    <div>
                        <InputLabel value="Notes" />
                        <textarea
                            className="mt-1 w-full rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-900"
                            rows={2}
                            value={runForm.data.notes}
                            onChange={(e) => runForm.setData('notes', e.target.value)}
                        />
                    </div>

                    <div className="flex justify-end gap-2">
                        <SecondaryButton type="button" onClick={() => setShowRun(false)}>Cancel</SecondaryButton>
                        <PrimaryButton disabled={runForm.processing}>Save QC Run</PrimaryButton>
                    </div>
                </form>
            </Modal>
        </AuthenticatedLayout>
    );
}
