import { useEffect, useRef, useState } from "react";
import { Head } from "@inertiajs/react";
import { IconAlertTriangle, IconLoader2, IconToolsKitchen2, IconBell } from "@tabler/icons-react";

const POLL_INTERVAL_MS = 5000;

/**
 * Public queue-display screen for an outlet (P4-04, no login, polling only — no sockets).
 * Identified by the outlet's opaque display token. Shows only orders the customer already
 * paid for: "Diproses" (being prepared) and "Siap Diambil" (ready to collect).
 */
export default function QueueDisplay({ token }) {
    const [status, setStatus] = useState("loading"); // loading | error | ready
    const [data, setData] = useState(null);
    const timerRef = useRef(null);

    useEffect(() => {
        let cancelled = false;

        async function poll() {
            try {
                const response = await window.axios.get(`/api/queue-display/${token}`);
                if (cancelled) return;

                setData(response.data.data);
                setStatus("ready");
            } catch (e) {
                if (!cancelled) setStatus("error");
            } finally {
                if (!cancelled) timerRef.current = setTimeout(poll, POLL_INTERVAL_MS);
            }
        }

        poll();

        return () => {
            cancelled = true;
            clearTimeout(timerRef.current);
        };
    }, [token]);

    return (
        <>
            <Head title="Layar Antrean" />

            <div className="min-h-screen bg-slate-900 px-8 py-10 text-white">
                {status === "loading" && (
                    <div className="flex min-h-[80vh] items-center justify-center">
                        <IconLoader2 size={40} className="animate-spin text-slate-400" />
                    </div>
                )}

                {status === "error" && !data && (
                    <div className="flex min-h-[80vh] flex-col items-center justify-center gap-3 text-center">
                        <IconAlertTriangle size={48} className="text-warning-400" />
                        <p className="text-lg text-slate-300">Layar antrean tidak ditemukan.</p>
                    </div>
                )}

                {data && (
                    <div className="mx-auto max-w-5xl">
                        <h1 className="mb-8 text-center text-2xl font-bold text-slate-100">
                            {data.outlet_name || "Layar Antrean"}
                        </h1>

                        <div className="grid grid-cols-1 gap-6 sm:grid-cols-2">
                            <QueueColumn
                                title="Diproses"
                                icon={IconToolsKitchen2}
                                accent="text-warning-400"
                                numbers={data.processing}
                            />
                            <QueueColumn
                                title="Siap Diambil"
                                icon={IconBell}
                                accent="text-success-400"
                                numbers={data.ready}
                            />
                        </div>
                    </div>
                )}
            </div>
        </>
    );
}

function QueueColumn({ title, icon: Icon, accent, numbers }) {
    return (
        <div className="rounded-3xl bg-slate-800 p-6">
            <p className={`mb-5 flex items-center gap-2 text-lg font-semibold ${accent}`}>
                <Icon size={22} /> {title}
            </p>

            {numbers.length === 0 ? (
                <p className="py-8 text-center text-slate-500">Belum ada pesanan</p>
            ) : (
                <div className="grid grid-cols-2 gap-3 sm:grid-cols-3">
                    {numbers.map((number) => (
                        <div
                            key={number}
                            className="rounded-2xl bg-slate-700 py-4 text-center text-xl font-bold tracking-wide text-slate-50"
                        >
                            {number}
                        </div>
                    ))}
                </div>
            )}
        </div>
    );
}
