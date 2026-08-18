import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, useForm } from '@inertiajs/react';
import { PageProps } from '@/types';
import PrimaryButton from '@/Components/PrimaryButton';
import TextInput from '@/Components/TextInput';
import InputLabel from '@/Components/InputLabel';
import InputError from '@/Components/InputError';
import { Settings, Save } from 'lucide-react';
import { FormEventHandler } from 'react';

interface SystemSetting {
    key: string;
    value: string;
    description: string;
}

export default function Index({ auth, settings }: PageProps<{
    settings: SystemSetting[];
}>) {
    const freeTrialDaysSetting = settings.find(s => s.key === 'free_trial_days');

    const { data, setData, post, processing, errors } = useForm({
        free_trial_days: freeTrialDaysSetting ? parseInt(freeTrialDaysSetting.value) : 0,
    });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('super-admin.settings.update'));
    };

    return (
        <AuthenticatedLayout
            header={<h2 className="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">System Settings</h2>}
        >
            <Head title="System Settings" />

            <div className="py-12">
                <div className="max-w-4xl mx-auto sm:px-6 lg:px-8">
                    <div className="bg-white dark:bg-gray-800 overflow-hidden shadow-sm sm:rounded-2xl border dark:border-gray-700 p-6">
                        <div className="flex items-center gap-3 mb-6 pb-4 border-b dark:border-gray-700">
                            <div className="p-3 bg-brand-500/10 text-brand-600 rounded-xl">
                                <Settings className="h-6 w-6" />
                            </div>
                            <div>
                                <h3 className="text-lg font-bold text-gray-900 dark:text-white">Global Configurations</h3>
                                <p className="text-sm text-gray-500">Manage platform-wide settings that affect all labs and users.</p>
                            </div>
                        </div>

                        <form onSubmit={submit} className="space-y-6">
                            <div className="bg-gray-50 dark:bg-gray-900/50 p-6 rounded-xl border dark:border-gray-700">
                                <div>
                                    <InputLabel htmlFor="free_trial_days" value="Free Trial Duration (Days)" className="font-bold text-gray-700 dark:text-gray-300 text-base" />
                                    <p className="text-xs text-gray-500 mb-3 mt-1">
                                        If set greater than 0, new labs can register without an access key and will be granted this many days of free access. If set to 0, an access key is strictly required during registration.
                                    </p>
                                    
                                    <div className="max-w-md">
                                        <TextInput
                                            id="free_trial_days"
                                            type="number"
                                            min="0"
                                            className="mt-1 block w-full"
                                            value={data.free_trial_days}
                                            onChange={(e) => setData('free_trial_days', parseInt(e.target.value) || 0)}
                                            required
                                        />
                                        <InputError message={errors.free_trial_days} className="mt-2" />
                                    </div>
                                </div>
                            </div>

                            <div className="flex items-center justify-end">
                                <PrimaryButton className="gap-2" disabled={processing}>
                                    <Save className="h-4 w-4" />
                                    Save Settings
                                </PrimaryButton>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
