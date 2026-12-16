import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link, router } from '@inertiajs/react';
import { PageProps } from '@/types';
import { Search } from 'lucide-react';
import { FormEvent, useState } from 'react';
import TextInput from '@/Components/TextInput';
import SecondaryButton from '@/Components/SecondaryButton';

interface StudyRow {
    id: number;
    accession_number: string;
    service_type: string;
    modality: string | null;
    status: string;
    priority: string;
    ordered_at: string | null;
    patient?: { first_name: string; last_name: string; patient_id: string };
    test_order?: { test?: { test_name: string } };
}

export default function Index({
    studies,
    filters,
    counts,
}: PageProps<{
    studies: { data: StudyRow[]; links: any[] };
    filters: { search?: string; status?: string; service_type?: string };
    counts?: { acquisition: number; reporting: number; final: number };
}>) {
    const [search, setSearch] = useState(filters.search || '');

    const submit = (e: FormEvent) => {
        e.preventDefault();
        router.get(route('diagnostic-studies.index'), {
            search,
            status: filters.status || 'all',
            service_type: filters.service_type || 'all',
        }, { preserveState: true });
    };

    return (
        <AuthenticatedLayout
            header={
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <h2 className="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">Imaging / ECG Studies</h2>
                    <Link href={route('diagnostic-studies.worklist')}>
                        <SecondaryButton>Open worklist</SecondaryButton>
                    </Link>
                </div>
            }
        >
            <Head title="Diagnostic Studies" />
            <div className="py-6">
                <div className="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-4">
                    {counts && (
                        <div className="grid grid-cols-1 sm:grid-cols-3 gap-3 text-sm">
                            <div className="rounded-lg bg-emerald-50 dark:bg-emerald-900/20 px-4 py-3">Acquisition queue: <strong>{counts.acquisition}</strong></div>
                            <div className="rounded-lg bg-indigo-50 dark:bg-indigo-900/20 px-4 py-3">Reporting queue: <strong>{counts.reporting}</strong></div>
                            <div className="rounded-lg bg-purple-50 dark:bg-purple-900/20 px-4 py-3">Finalized: <strong>{counts.final}</strong></div>
                        </div>
                    )}

                    <form onSubmit={submit} className="flex flex-wrap gap-3 items-end">
                        <div className="flex-1 min-w-[200px]">
                            <TextInput className="w-full" value={search} onChange={(e) => setSearch(e.target.value)} placeholder="Search accession or patient..." />
                        </div>
                        <select
                            className="rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-900"
                            value={filters.service_type || 'all'}
                            onChange={(e) => router.get(route('diagnostic-studies.index'), { ...filters, search, service_type: e.target.value }, { preserveState: true })}
                        >
                            <option value="all">All services</option>
                            <option value="imaging">Imaging</option>
                            <option value="ecg">ECG</option>
                        </select>
                        <select
                            className="rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-900"
                            value={filters.status || 'all'}
                            onChange={(e) => router.get(route('diagnostic-studies.index'), { ...filters, search, status: e.target.value }, { preserveState: true })}
                        >
                            <option value="all">All statuses</option>
                            {['scheduled', 'arrived', 'acquired', 'reporting', 'preliminary', 'final', 'cancelled'].map((s) => (
                                <option key={s} value={s}>{s}</option>
                            ))}
                        </select>
                        <button type="submit" className="inline-flex items-center px-3 py-2 bg-gray-800 text-white text-sm rounded-md">
                            <Search className="h-4 w-4 mr-1" /> Search
                        </button>
                    </form>

                    <div className="bg-white dark:bg-gray-800 shadow-sm sm:rounded-lg overflow-hidden">
                        <table className="min-w-full divide-y divide-gray-200 dark:divide-gray-700 text-sm">
                            <thead className="bg-gray-50 dark:bg-gray-900/40">
                                <tr>
                                    <th className="px-4 py-3 text-left">Accession</th>
                                    <th className="px-4 py-3 text-left">Patient</th>
                                    <th className="px-4 py-3 text-left">Service</th>
                                    <th className="px-4 py-3 text-left">Modality</th>
                                    <th className="px-4 py-3 text-left">Status</th>
                                    <th className="px-4 py-3 text-left"></th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-gray-100 dark:divide-gray-700">
                                {studies.data.map((study) => (
                                    <tr key={study.id}>
                                        <td className="px-4 py-3 font-mono text-xs">{study.accession_number}</td>
                                        <td className="px-4 py-3">
                                            {study.patient?.first_name} {study.patient?.last_name}
                                            <div className="text-xs text-gray-500">{study.patient?.patient_id}</div>
                                        </td>
                                        <td className="px-4 py-3 capitalize">{study.service_type}</td>
                                        <td className="px-4 py-3">{study.modality || '—'} · {study.test_order?.test?.test_name}</td>
                                        <td className="px-4 py-3 capitalize">{study.status}</td>
                                        <td className="px-4 py-3 text-right">
                                            <Link href={route('diagnostic-studies.show', study.id)} className="text-indigo-600 hover:underline">
                                                Open
                                            </Link>
                                        </td>
                                    </tr>
                                ))}
                                {studies.data.length === 0 && (
                                    <tr>
                                        <td colSpan={6} className="px-4 py-8 text-center text-gray-500 italic">
                                            No imaging/ECG studies yet. Check in an appointment with an imaging or ECG service.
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
