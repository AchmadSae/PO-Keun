import { Head, useForm } from "@inertiajs/react";

export default function PlatformLogin() {
    const { data, setData, post, processing, errors, reset } = useForm({
        email: "",
        password: "",
        remember: false,
    });

    const submit = (e) => {
        e.preventDefault();
        post(route("platform.login.store"), { onFinish: () => reset("password") });
    };

    return (
        <>
            <Head title="Operator Platform" />
            <div className="min-h-screen flex items-center justify-center bg-slate-50 dark:bg-slate-950 p-6">
                <form onSubmit={submit} className="w-full max-w-sm space-y-4 bg-white dark:bg-slate-900 p-6 rounded-xl shadow">
                    <h1 className="text-xl font-bold text-slate-900 dark:text-white">Operator Platform</h1>
                    <div>
                        <label className="block text-sm text-slate-700 dark:text-slate-300" htmlFor="email">Email</label>
                        <input
                            id="email"
                            type="email"
                            value={data.email}
                            onChange={(e) => setData("email", e.target.value)}
                            className="mt-1 w-full rounded-lg border-slate-300 dark:bg-slate-800 dark:border-slate-700"
                            autoComplete="username"
                            required
                        />
                        {errors.email && <p className="mt-1 text-sm text-danger-600">{errors.email}</p>}
                    </div>
                    <div>
                        <label className="block text-sm text-slate-700 dark:text-slate-300" htmlFor="password">Password</label>
                        <input
                            id="password"
                            type="password"
                            value={data.password}
                            onChange={(e) => setData("password", e.target.value)}
                            className="mt-1 w-full rounded-lg border-slate-300 dark:bg-slate-800 dark:border-slate-700"
                            autoComplete="current-password"
                            required
                        />
                        {errors.password && <p className="mt-1 text-sm text-danger-600">{errors.password}</p>}
                    </div>
                    <button
                        type="submit"
                        disabled={processing}
                        className="w-full rounded-lg bg-primary-600 hover:bg-primary-700 text-white py-2 font-medium disabled:opacity-50"
                    >
                        Masuk
                    </button>
                </form>
            </div>
        </>
    );
}
