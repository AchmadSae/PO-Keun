import { Head, Link } from "@inertiajs/react";

export default function Landing() {
    return (
        <>
            <Head title="PO-keun" />
            <div className="min-h-screen flex items-center justify-center bg-slate-50 dark:bg-slate-950 p-6">
                <div className="max-w-lg text-center">
                    <h1 className="text-3xl font-bold text-slate-900 dark:text-white">PO-keun</h1>
                    <p className="mt-3 text-slate-600 dark:text-slate-400">
                        Platform POS untuk F&amp;B dan Retail. Merchant masuk melalui domain bisnis masing-masing,
                        misalnya <span className="font-mono">nama-bisnis.{window.location.hostname}</span>.
                    </p>
                    <Link
                        href={route("platform.login")}
                        className="inline-block mt-6 text-sm font-medium text-primary-600 hover:text-primary-700"
                    >
                        Masuk sebagai operator platform
                    </Link>
                </div>
            </div>
        </>
    );
}
