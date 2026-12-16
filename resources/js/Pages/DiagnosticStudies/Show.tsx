import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, useForm, Link, router, usePage } from '@inertiajs/react';
import { PageProps } from '@/types';
import InputLabel from '@/Components/InputLabel';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import TextInput from '@/Components/TextInput';
import InputError from '@/Components/InputError';
import { FormEventHandler, useEffect, useMemo, useState } from 'react';

interface StudyFile {
    id: number;
    original_name: string;
    file_type: string;
    url?: string | null;
    mime_type?: string | null;
    size_bytes?: number | null;
    is_viewable?: boolean;
}

interface Resource {
    id: number;
    name: string;
    resource_type: string;
    modality: string | null;
}

interface Study {
    id: number;
    accession_number: string;
    service_type: string;
    modality: string | null;
    body_part: string | null;
    priority: string;
    status: string;
    technique: string | null;
    findings: string | null;
    impression: string | null;
    clinical_history: string | null;
    contrast_used?: boolean;
    contrast_agent?: string | null;
    contrast_volume_ml?: string | number | null;
    radiation_dose_mgy?: string | number | null;
    resource_id?: number | null;
    acquired_at?: string | null;
    reported_at?: string | null;
    finalized_at?: string | null;
    share_expires_at?: string | null;
    patient?: {
        first_name: string;
        last_name: string;
        patient_id: string;
        sex?: string;
    };
    test_order?: {
        order_number: string;
        test?: { test_name: string; department?: string };
    };
    files?: StudyFile[];
    resource?: Resource | null;
    reported_by?: { first_name: string; last_name: string } | null;
    finalized_by?: { first_name: string; last_name: string } | null;
}

export default function Show({
    study,
    resources = [],
    shareUrl,
    flashShareUrl,
    canAcquire,
    canReport,
    canFinalize,
    canPrint,
}: PageProps<{
    study: Study;
    resources?: Resource[];
    shareUrl?: string | null;
    flashShareUrl?: string | null;
    canAcquire: boolean;
    canReport: boolean;
    canFinalize: boolean;
    canPrint: boolean;
}>) {
    const page = usePage<any>();
    const activeShare = flashShareUrl || page.props.flash?.share_url || shareUrl || null;
    const [copied, setCopied] = useState(false);
    const [viewerIndex, setViewerIndex] = useState<number | null>(null);

    const files = study.files || [];
    const viewableFiles = useMemo(
        () => files.filter((f) => f.is_viewable || f.file_type === 'image' || f.file_type === 'pdf' || (f.mime_type || '').startsWith('image/')),
        [files],
    );
    const activeViewer = viewerIndex !== null ? viewableFiles[viewerIndex] : null;

    const formatBytes = (n?: number | null) => {
        if (!n || n < 1) return '';
        if (n < 1024) return `${n} B`;
        if (n < 1024 * 1024) return `${(n / 1024).toFixed(1)} KB`;
        return `${(n / (1024 * 1024)).toFixed(1)} MB`;
    };

    const openViewerFor = (file: StudyFile) => {
        const idx = viewableFiles.findIndex((f) => f.id === file.id);
        if (idx >= 0) setViewerIndex(idx);
        else if (file.url) window.open(file.url, '_blank');
    };

    useEffect(() => {
        if (viewerIndex === null) return;
        const onKey = (e: KeyboardEvent) => {
            if (e.key === 'Escape') setViewerIndex(null);
            if (e.key === 'ArrowLeft') setViewerIndex((i) => (i !== null && i > 0 ? i - 1 : i));
            if (e.key === 'ArrowRight') {
                setViewerIndex((i) => (i !== null && i < viewableFiles.length - 1 ? i + 1 : i));
            }
        };
        window.addEventListener('keydown', onKey);
        return () => window.removeEventListener('keydown', onKey);
    }, [viewerIndex, viewableFiles.length]);

    const { data, setData, put, processing, errors } = useForm({
        body_part: study.body_part || '',
        priority: study.priority || 'routine',
        status: study.status,
        technique: study.technique || '',
        findings: study.findings || '',
        impression: study.impression || '',
        clinical_history: study.clinical_history || '',
        contrast_used: !!study.contrast_used,
        contrast_agent: study.contrast_agent || '',
        contrast_volume_ml: study.contrast_volume_ml ?? '',
        radiation_dose_mgy: study.radiation_dose_mgy ?? '',
        resource_id: study.resource_id ? String(study.resource_id) : '',
    });

    const fileForm = useForm({
        file: null as File | null,
        file_type: study.service_type === 'ecg' ? 'ecg' : 'image',
    });

    const title = study.service_type === 'ecg' ? 'ECG Study' : 'Imaging Study';
    const locked = study.status === 'final';

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        put(route('diagnostic-studies.update', study.id));
    };

    const uploadFile: FormEventHandler = (e) => {
        e.preventDefault();
        if (!fileForm.data.file) return;
        fileForm.post(route('diagnostic-studies.files.store', study.id), {
            forceFormData: true,
        });
    };

    const copyShare = async () => {
        if (!activeShare) return;
        await navigator.clipboard.writeText(activeShare);
        setCopied(true);
        setTimeout(() => setCopied(false), 2000);
    };

    const flashSuccess = useMemo(() => page.props.flash?.success, [page.props.flash]);

    return (
        <AuthenticatedLayout
            header={
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <h2 className="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">
                        {title} · {study.accession_number}
                    </h2>
                    <div className="flex flex-wrap gap-2">
                        <Link href={route('diagnostic-studies.worklist')}>
                            <SecondaryButton>Worklist</SecondaryButton>
                        </Link>
                        <Link href={route('diagnostic-studies.index')}>
                            <SecondaryButton>All studies</SecondaryButton>
                        </Link>
                        {canPrint && (
                            <>
                                <a href={route('diagnostic-studies.print', study.id)} target="_blank" rel="noreferrer">
                                    <SecondaryButton>Print</SecondaryButton>
                                </a>
                                <a href={route('diagnostic-studies.pdf', study.id)}>
                                    <SecondaryButton>PDF</SecondaryButton>
                                </a>
                            </>
                        )}
                    </div>
                </div>
            }
        >
            <Head title={`${title} ${study.accession_number}`} />

            <div className="py-6">
                <div className="max-w-4xl mx-auto sm:px-6 lg:px-8 space-y-6">
                    {(flashSuccess || activeShare) && (
                        <div className="rounded-md bg-emerald-50 dark:bg-emerald-900/20 border border-emerald-200 dark:border-emerald-800 p-3 text-sm text-emerald-800 dark:text-emerald-200">
                            {flashSuccess}
                            {activeShare && (
                                <div className="mt-2 flex flex-wrap items-center gap-2">
                                    <code className="text-xs break-all bg-white/60 dark:bg-black/20 px-2 py-1 rounded">{activeShare}</code>
                                    <SecondaryButton type="button" onClick={copyShare}>{copied ? 'Copied' : 'Copy link'}</SecondaryButton>
                                </div>
                            )}
                        </div>
                    )}

                    <div className="bg-white dark:bg-gray-800 shadow-sm sm:rounded-lg p-6 grid grid-cols-1 md:grid-cols-2 gap-4 text-sm">
                        <div>
                            <div className="text-xs uppercase text-gray-500">Patient</div>
                            <div className="font-semibold">
                                {study.patient?.first_name} {study.patient?.last_name}
                            </div>
                            <div className="text-gray-500">{study.patient?.patient_id}</div>
                        </div>
                        <div>
                            <div className="text-xs uppercase text-gray-500">Order / Service</div>
                            <div className="font-semibold">{study.test_order?.order_number}</div>
                            <div className="text-gray-500">
                                {study.test_order?.test?.test_name} · {study.modality || study.service_type}
                            </div>
                            <div className="mt-1 inline-flex items-center rounded px-2 py-0.5 text-xs font-semibold uppercase bg-gray-100 dark:bg-gray-700">
                                {study.status}
                            </div>
                        </div>
                    </div>

                    <div className="bg-white dark:bg-gray-800 shadow-sm sm:rounded-lg p-4 flex flex-wrap gap-2">
                        {canAcquire && ['scheduled', 'arrived'].includes(study.status) && (
                            <PrimaryButton
                                className="bg-emerald-600 hover:bg-emerald-700"
                                onClick={() => router.post(route('diagnostic-studies.acquire', study.id))}
                            >
                                Mark acquired
                            </PrimaryButton>
                        )}
                        {canReport && ['acquired', 'reporting', 'preliminary'].includes(study.status) && study.status !== 'reporting' && (
                            <PrimaryButton
                                className="bg-indigo-600 hover:bg-indigo-700"
                                onClick={() => router.post(route('diagnostic-studies.start-reporting', study.id))}
                            >
                                Start reporting
                            </PrimaryButton>
                        )}
                        {canFinalize && ['acquired', 'reporting', 'preliminary'].includes(study.status) && (
                            <PrimaryButton
                                className="bg-purple-600 hover:bg-purple-700"
                                onClick={() => {
                                    if (confirm('Finalize this study? It will be marked complete.')) {
                                        router.post(route('diagnostic-studies.finalize', study.id));
                                    }
                                }}
                            >
                                Finalize report
                            </PrimaryButton>
                        )}
                        <SecondaryButton
                            type="button"
                            onClick={() => router.post(route('diagnostic-studies.share', study.id), { days: 7 })}
                        >
                            Create referrer share link
                        </SecondaryButton>
                        {activeShare && (
                            <SecondaryButton
                                type="button"
                                onClick={() => router.delete(route('diagnostic-studies.share.revoke', study.id))}
                            >
                                Revoke share
                            </SecondaryButton>
                        )}
                    </div>

                    <form onSubmit={uploadFile} className="bg-white dark:bg-gray-800 shadow-sm sm:rounded-lg p-6 space-y-4">
                        <div>
                            <h3 className="font-semibold text-sm uppercase tracking-wide text-gray-600 dark:text-gray-300">Study media</h3>
                            <p className="text-xs text-gray-500 mt-1">
                                Attach images, ECG exports, PDFs, or DICOM files. Images and PDFs open in the built-in viewer; DICOM is stored for later PACS/viewer support.
                            </p>
                        </div>
                        <div className="flex flex-wrap gap-3 items-end">
                            <div>
                                <InputLabel value="File" />
                                <input
                                    type="file"
                                    className="mt-1 block text-sm"
                                    onChange={(e) => fileForm.setData('file', e.target.files?.[0] || null)}
                                />
                            </div>
                            <div>
                                <InputLabel value="Type" />
                                <select
                                    className="mt-1 rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-900"
                                    value={fileForm.data.file_type}
                                    onChange={(e) => fileForm.setData('file_type', e.target.value)}
                                >
                                    <option value="image">Image</option>
                                    <option value="ecg">ECG</option>
                                    <option value="dicom">DICOM</option>
                                    <option value="pdf">PDF</option>
                                    <option value="other">Other</option>
                                </select>
                            </div>
                            <PrimaryButton disabled={fileForm.processing || !fileForm.data.file}>Upload</PrimaryButton>
                        </div>

                        {files.length > 0 && (
                            <div className="grid grid-cols-2 sm:grid-cols-3 gap-3">
                                {files.map((f) => {
                                    const isImage = f.file_type === 'image' || (f.mime_type || '').startsWith('image/');
                                    const isPdf = f.file_type === 'pdf' || f.mime_type === 'application/pdf';
                                    const isDicom = f.file_type === 'dicom';
                                    return (
                                        <div key={f.id} className="border border-gray-200 dark:border-gray-700 rounded-lg overflow-hidden bg-gray-50 dark:bg-gray-900/40">
                                            <button
                                                type="button"
                                                className="block w-full text-left"
                                                onClick={() => {
                                                    if (isImage || isPdf) openViewerFor(f);
                                                    else if (f.url) window.open(route('diagnostic-studies.files.download', [study.id, f.id]), '_blank');
                                                }}
                                            >
                                                {isImage && f.url ? (
                                                    <img src={f.url} alt={f.original_name} className="w-full h-28 object-cover bg-black/5" />
                                                ) : (
                                                    <div className="h-28 flex items-center justify-center text-xs uppercase tracking-wide text-gray-500 dark:text-gray-400 px-2 text-center">
                                                        {isPdf ? 'PDF' : isDicom ? 'DICOM' : f.file_type}
                                                    </div>
                                                )}
                                            </button>
                                            <div className="p-2 space-y-1">
                                                <div className="text-xs font-medium truncate" title={f.original_name}>{f.original_name}</div>
                                                <div className="text-[10px] text-gray-500 uppercase">
                                                    {f.file_type}{formatBytes(f.size_bytes) ? ` · ${formatBytes(f.size_bytes)}` : ''}
                                                </div>
                                                <div className="flex gap-2 pt-1">
                                                    {(isImage || isPdf) && (
                                                        <button type="button" className="text-[11px] text-indigo-600" onClick={() => openViewerFor(f)}>View</button>
                                                    )}
                                                    <a
                                                        href={route('diagnostic-studies.files.download', [study.id, f.id])}
                                                        className="text-[11px] text-gray-600 dark:text-gray-300"
                                                    >
                                                        Download
                                                    </a>
                                                    <button
                                                        type="button"
                                                        className="text-[11px] text-red-600 ml-auto"
                                                        onClick={() => {
                                                            if (confirm('Remove this file?')) {
                                                                router.delete(route('diagnostic-studies.files.destroy', [study.id, f.id]));
                                                            }
                                                        }}
                                                    >
                                                        Remove
                                                    </button>
                                                </div>
                                            </div>
                                        </div>
                                    );
                                })}
                            </div>
                        )}
                        {files.length === 0 && (
                            <p className="text-sm text-gray-500 italic">No media attached yet.</p>
                        )}
                    </form>

                    {activeViewer && (
                        <div
                            className="fixed inset-0 z-50 bg-black/80 flex flex-col"
                            role="dialog"
                            aria-modal="true"
                            aria-labelledby="study-media-viewer-title"
                        >
                            <div className="flex items-center justify-between px-4 py-3 text-white">
                                <div id="study-media-viewer-title" className="text-sm truncate pr-4">
                                    {activeViewer.original_name}
                                    <span className="ml-2 text-white/60 uppercase text-xs">{activeViewer.file_type}</span>
                                </div>
                                <div className="flex items-center gap-2 shrink-0">
                                    <button
                                        type="button"
                                        className="px-3 py-1 text-sm rounded bg-white/10 hover:bg-white/20 disabled:opacity-40"
                                        disabled={viewerIndex === 0}
                                        aria-label="Previous file"
                                        onClick={() => setViewerIndex((i) => (i !== null && i > 0 ? i - 1 : i))}
                                    >
                                        Prev
                                    </button>
                                    <button
                                        type="button"
                                        className="px-3 py-1 text-sm rounded bg-white/10 hover:bg-white/20 disabled:opacity-40"
                                        disabled={viewerIndex === null || viewerIndex >= viewableFiles.length - 1}
                                        aria-label="Next file"
                                        onClick={() => setViewerIndex((i) => (i !== null && i < viewableFiles.length - 1 ? i + 1 : i))}
                                    >
                                        Next
                                    </button>
                                    <a
                                        href={route('diagnostic-studies.files.download', [study.id, activeViewer.id])}
                                        className="px-3 py-1 text-sm rounded bg-white/10 hover:bg-white/20"
                                        aria-label={`Download ${activeViewer.original_name}`}
                                    >
                                        Download
                                    </a>
                                    <button
                                        type="button"
                                        className="px-3 py-1 text-sm rounded bg-white text-black"
                                        aria-label="Close media viewer"
                                        autoFocus
                                        onClick={() => setViewerIndex(null)}
                                    >
                                        Close
                                    </button>
                                </div>
                            </div>
                            <div className="flex-1 flex items-center justify-center p-4 overflow-auto">
                                {(activeViewer.file_type === 'pdf' || activeViewer.mime_type === 'application/pdf') ? (
                                    <iframe
                                        title={activeViewer.original_name}
                                        src={activeViewer.url || route('diagnostic-studies.files.view', [study.id, activeViewer.id])}
                                        className="w-full h-full min-h-[70vh] bg-white rounded"
                                    />
                                ) : (
                                    <img
                                        src={activeViewer.url || route('diagnostic-studies.files.view', [study.id, activeViewer.id])}
                                        alt={activeViewer.original_name}
                                        className="max-w-full max-h-[80vh] object-contain"
                                    />
                                )}
                            </div>
                            {activeViewer.file_type === 'dicom' && (
                                <div className="px-4 py-2 text-center text-xs text-white/70">
                                    DICOM pixel decode is not enabled yet — download and open in a DICOM viewer. Full PACS viewer is next.
                                </div>
                            )}
                        </div>
                    )}

                    <form onSubmit={submit} className="bg-white dark:bg-gray-800 shadow-sm sm:rounded-lg p-6 space-y-4">
                        <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
                            <div>
                                <InputLabel value="Body part" />
                                <TextInput className="mt-1 w-full" disabled={locked && !canFinalize} value={data.body_part} onChange={(e) => setData('body_part', e.target.value)} />
                                <InputError message={errors.body_part} />
                            </div>
                            <div>
                                <InputLabel value="Priority" />
                                <select disabled={locked && !canFinalize} className="mt-1 w-full rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-900" value={data.priority} onChange={(e) => setData('priority', e.target.value)}>
                                    <option value="routine">Routine</option>
                                    <option value="urgent">Urgent</option>
                                    <option value="stat">STAT</option>
                                </select>
                            </div>
                            <div>
                                <InputLabel value="Status" />
                                <select disabled={locked && !canFinalize} className="mt-1 w-full rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-900" value={data.status} onChange={(e) => setData('status', e.target.value)}>
                                    {['scheduled', 'arrived', 'acquired', 'reporting', 'preliminary', 'final', 'cancelled'].map((s) => (
                                        <option key={s} value={s}>{s}</option>
                                    ))}
                                </select>
                                <InputError message={errors.status} />
                            </div>
                        </div>

                        <div>
                            <InputLabel value="Room / machine" />
                            <select
                                disabled={locked && !canFinalize}
                                className="mt-1 w-full rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-900"
                                value={data.resource_id}
                                onChange={(e) => setData('resource_id', e.target.value)}
                            >
                                <option value="">Unassigned</option>
                                {resources.map((r) => (
                                    <option key={r.id} value={r.id}>
                                        {r.name} ({r.resource_type}{r.modality ? ` · ${r.modality}` : ''})
                                    </option>
                                ))}
                            </select>
                            <p className="text-[11px] text-gray-500 mt-1">
                                Manage rooms/machines under Lab settings → Rooms / Machines.
                            </p>
                        </div>

                        <div>
                            <InputLabel value="Clinical history" />
                            <textarea disabled={locked && !canFinalize} className="mt-1 w-full rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-900" rows={2} value={data.clinical_history} onChange={(e) => setData('clinical_history', e.target.value)} />
                        </div>

                        {study.service_type === 'imaging' && (
                            <>
                                <div>
                                    <InputLabel value="Technique" />
                                    <textarea disabled={locked && !canFinalize} className="mt-1 w-full rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-900" rows={2} value={data.technique} onChange={(e) => setData('technique', e.target.value)} />
                                </div>
                                <div className="grid grid-cols-1 md:grid-cols-3 gap-4 border rounded-md p-3 border-gray-200 dark:border-gray-700">
                                    <label className="inline-flex items-center gap-2 text-sm md:col-span-3">
                                        <input
                                            type="checkbox"
                                            disabled={locked && !canFinalize}
                                            checked={data.contrast_used}
                                            onChange={(e) => setData('contrast_used', e.target.checked)}
                                        />
                                        Contrast used
                                    </label>
                                    <div>
                                        <InputLabel value="Contrast agent" />
                                        <TextInput className="mt-1 w-full" disabled={!data.contrast_used || (locked && !canFinalize)} value={data.contrast_agent} onChange={(e) => setData('contrast_agent', e.target.value)} />
                                    </div>
                                    <div>
                                        <InputLabel value="Volume (ml)" />
                                        <TextInput className="mt-1 w-full" disabled={!data.contrast_used || (locked && !canFinalize)} value={data.contrast_volume_ml} onChange={(e) => setData('contrast_volume_ml', e.target.value)} />
                                    </div>
                                    <div>
                                        <InputLabel value="Dose (mGy)" />
                                        <TextInput className="mt-1 w-full" disabled={locked && !canFinalize} value={data.radiation_dose_mgy} onChange={(e) => setData('radiation_dose_mgy', e.target.value)} />
                                    </div>
                                </div>
                            </>
                        )}

                        <div>
                            <InputLabel value={study.service_type === 'ecg' ? 'Interpretation / findings' : 'Findings'} />
                            <textarea disabled={locked && !canFinalize} className="mt-1 w-full rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-900" rows={6} value={data.findings} onChange={(e) => setData('findings', e.target.value)} />
                            <InputError message={errors.findings} />
                        </div>

                        <div>
                            <InputLabel value={study.service_type === 'ecg' ? 'Conclusion' : 'Impression'} />
                            <textarea disabled={locked && !canFinalize} className="mt-1 w-full rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-900" rows={4} value={data.impression} onChange={(e) => setData('impression', e.target.value)} />
                            <InputError message={errors.impression} />
                        </div>

                        <div className="flex justify-between items-center text-xs text-gray-500">
                            <div>
                                {study.reported_by && <div>Reported by {study.reported_by.first_name} {study.reported_by.last_name}</div>}
                                {study.finalized_by && <div>Finalized by {study.finalized_by.first_name} {study.finalized_by.last_name}</div>}
                            </div>
                            {(!locked || canFinalize) && (
                                <PrimaryButton disabled={processing}>Save study</PrimaryButton>
                            )}
                        </div>
                    </form>
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
