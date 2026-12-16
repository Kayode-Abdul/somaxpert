import React, { Component, ErrorInfo, ReactNode } from 'react';
import { AlertTriangle, RefreshCw, Home } from 'lucide-react';

interface Props {
    children: ReactNode;
}

interface State {
    hasError: boolean;
    error: Error | null;
    errorInfo: ErrorInfo | null;
}

export default class ErrorBoundary extends Component<Props, State> {
    public state: State = {
        hasError: false,
        error: null,
        errorInfo: null,
    };

    public static getDerivedStateFromError(error: Error): State {
        return { hasError: true, error, errorInfo: null };
    }

    public componentDidCatch(error: Error, errorInfo: ErrorInfo) {
        console.error('ErrorBoundary caught rendering error:', error, errorInfo);
        this.setState({ error, errorInfo });
    }

    public render() {
        if (this.state.hasError) {
            return (
                <div className="min-h-screen flex items-center justify-center bg-gray-50 dark:bg-gray-900 p-6 font-sans">
                    <div className="max-w-xl w-full bg-white dark:bg-gray-800 rounded-2xl shadow-xl border border-gray-200 dark:border-gray-700 p-8 text-center">
                        <div className="w-16 h-16 bg-red-100 dark:bg-red-900/30 text-red-600 dark:text-red-400 rounded-full flex items-center justify-center mx-auto mb-4">
                            <AlertTriangle className="w-8 h-8" />
                        </div>
                        <h2 className="text-xl font-bold text-gray-900 dark:text-white mb-2">
                            Something went wrong loading this screen
                        </h2>
                        <p className="text-sm text-gray-600 dark:text-gray-300 mb-6">
                            {this.state.error?.message || 'An unexpected rendering error occurred.'}
                        </p>

                        {this.state.error?.stack && (
                            <details className="text-left bg-gray-50 dark:bg-gray-950 p-3 rounded-lg text-xs font-mono text-gray-600 dark:text-gray-400 mb-6 overflow-x-auto max-h-48 border border-gray-200 dark:border-gray-800">
                                <summary className="cursor-pointer font-semibold mb-1 text-gray-700 dark:text-gray-300">Technical Details</summary>
                                <pre className="whitespace-pre-wrap">{this.state.error.stack}</pre>
                            </details>
                        )}

                        <div className="flex justify-center gap-3">
                            <button
                                onClick={() => {
                                    this.setState({ hasError: false, error: null });
                                    window.location.reload();
                                }}
                                className="inline-flex items-center gap-2 px-5 py-2.5 bg-blue-600 hover:bg-blue-700 text-white font-semibold rounded-lg text-sm transition-colors shadow-sm"
                            >
                                <RefreshCw className="w-4 h-4" />
                                Reload
                            </button>
                            <a
                                href="/dashboard"
                                className="inline-flex items-center gap-2 px-5 py-2.5 bg-gray-100 hover:bg-gray-200 dark:bg-gray-700 dark:hover:bg-gray-600 text-gray-700 dark:text-gray-200 font-semibold rounded-lg text-sm transition-colors"
                            >
                                <Home className="w-4 h-4" />
                                Back to Dashboard
                            </a>
                        </div>
                    </div>
                </div>
            );
        }

        return this.props.children;
    }
}
