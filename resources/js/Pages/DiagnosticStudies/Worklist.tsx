import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link, router } from '@inertiajs/react';
import { PageProps } from '@/types';
import SecondaryButton from '@/Components/SecondaryButton';

interface StudyRow {
    id: number;
    accession_number: string;
    service_type: string;
    modality: string | null;
    status: string;
    priority: string;
    ordered_at?: string | null;
    acquired_at?: string | null;
    patient?: { first_name: string; last_name: string; patient_id: string };
    test_order?: { test?: { test_name: string } };
    resource?: { name: string; resource_type: string; modality: string | null } | null;
}

export default function Worklist({
    studies,
    queue,
    counts,
}: PageProps<{
    studies: { data: StudyRow[] };
    queue: 'acquisition' | 'reporting';
    counts: { acquisition: number; reporting: number; final: number };
}>) {
    const setQueue = (next: 'acquisition' | 'reporting') => {
        router.get(route('diagnostic-studies.worklist'), { queue: next }, { preserveState: true });
    };

    return (
        <AuthenticatedLayout
            header={
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <h2 className="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">
                        Modality Worklist
                    </h2>
                    <div className="flex gap-2">
                        <Link href={route('diagnostic-studies.index')}>
                            <SecondaryButton>All studies</SecondaryButton>
                        </Link>
                    </div>
                </div>
            }
        >
            <Head title="Modality Worklist" />

            <div className="py-6">
                <div className="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-4">
                    <div className="flex flex-wrap gap-2">
                        <button
                            type="button"
                            onClick={() => setQueue('acquisition')}
                            className={`px-4 py-2 rounded-md text-sm font-medium ${
                                queue === 'acquisition'
                                    ? 'bg-emerald-600 text-white'
                                    : 'bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700'
                            }`}
                        >
                            Acquisition queue ({counts.acquisition})
                        </button>
                        <button
                            type="button"
                            onClick={() => setQueue('reporting')}
                            className={`px-4 py-2 rounded-md text-sm font-medium ${
                                queue === 'reporting'
                                    ? 'bg-indigo-600 text-white'
                                    : 'bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700'
                            }`}
                        >
                            Reporting queue ({counts.reporting})
                        </button>
                        <span className="px-3 py-2 text-sm text-gray-500">Finalized: {counts.final}</span>
                    </div>

                    <div className="bg-white dark:bg-gray-800 shadow-sm sm:rounded-lg overflow-hidden">
                        <table className="min-w-full divide-y divide-gray-200 dark:divide-gray-700 text-sm">
                            <thead className="bg-gray-50 dark:bg-gray-900/40">
                                <tr>
                                    <th className="px-4 py-3 text-left">Priority</th>
                                    <th className="px-4 py-3 text-left">Accession</th>
                                    <th className="px-4 py-3 text-left">Patient</th>
                                    <th className="px-4 py-3 text-left">Exam</th>
                                    <th className="px-4 py-3 text-left">Resource</th>
                                    <th className="px-4 py-3 text-left">Status</th>
                                    <th className="px-4 py-3 text-right"></th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-gray-100 dark:divide-gray-700">
                                {studies.data.map((study) => (
                                    <tr key={study.id}>
                                        <td className="px-4 py-3 uppercase text-xs font-bold">{study.priority}</td>
                                        <td className="px-4 py-3 font-mono text-xs">{study.accession_number}</td>
                                        <td className="px-4 py-3">
                                            {study.patient?.first_name} {study.patient?.last_name}
                                            <div className="text-xs text-gray-500">{study.patient?.patient_id}</div>
                                        </td>
                                        <td className="px-4 py-3">
                                            {study.modality || study.service_type} · {study.test_order?.test?.test_name}
                                        </td>
                                        <td className="px-4 py-3 text-xs text-gray-600 dark:text-gray-300">
                                            {study.resource?.name || '—'}
                                        </td>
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
                                        <td colSpan={7} className="px-4 py-10 text-center text-gray-500 italic">
                                            No items in this queue.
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
