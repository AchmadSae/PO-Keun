import React from "react";
import { Head } from "@inertiajs/react";
import DashboardLayout from "@/Layouts/DashboardLayout";
import { IconCreditCard } from "@tabler/icons-react";

const dateFormat = new Intl.DateTimeFormat("id-ID", { dateStyle: "long" });
const rupiah = new Intl.NumberFormat("id-ID", { style: "currency", currency: "IDR", maximumFractionDigits: 0 });

// What each status means for the people using the account.
const STATUS = {
    trialing: { title: "Masa percobaan", tone: "ok", text: "Semua fitur paket Anda aktif selama masa percobaan." },
    active: { title: "Langganan aktif", tone: "ok", text: "Semua fitur paket Anda aktif." },
    past_due: {
        title: "Pembayaran jatuh tempo",
        tone: "warn",
        text: "Semua fitur tetap berjalan. Selesaikan pembayaran invoice agar layanan tidak ditangguhkan.",
    },
    grace: {
        title: "Masa tenggang",
        tone: "warn",
        text: "Semua fitur tetap berjalan untuk sementara. Selesaikan pembayaran invoice sebelum layanan ditangguhkan.",
    },
    suspended: {
        title: "Langganan ditangguhkan",
        tone: "danger",
        text: "Kasir, produk, laporan, dan fitur bisnis lainnya dinonaktifkan. Data Anda aman dan tidak dihapus. Layanan aktif kembali setelah invoice dibayar.",
    },
    cancelled: { title: "Langganan dibatalkan", tone: "danger", text: "Layanan tidak aktif. Hubungi pengelola untuk mengaktifkannya kembali." },
    expired: { title: "Langganan berakhir", tone: "danger", text: "Layanan tidak aktif. Hubungi pengelola untuk memperpanjang." },
    none: { title: "Belum ada langganan", tone: "danger", text: "Akun bisnis ini belum memiliki langganan aktif. Hubungi pengelola." },
};

const TONE = {
    ok: "border-emerald-200 bg-emerald-50 text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950/30 dark:text-emerald-200",
    warn: "border-amber-200 bg-amber-50 text-amber-800 dark:border-amber-800 dark:bg-amber-950/30 dark:text-amber-200",
    danger: "border-red-200 bg-red-50 text-red-800 dark:border-red-800 dark:bg-red-950/30 dark:text-red-200",
};

export default function SubscriptionShow({ subscription, canSeeInvoice }) {
    const info = STATUS[subscription.status] ?? STATUS.none;
    const { invoice, suspends_at: suspendsAt } = subscription;

    return (
        <>
            <Head title="Langganan" />

            <h1 className="mb-6 flex items-center gap-2 text-2xl font-bold text-slate-900 dark:text-white">
                <IconCreditCard size={28} className="text-primary-500" />
                Langganan
            </h1>

            <div className={`rounded-2xl border px-5 py-5 ${TONE[info.tone]}`}>
                <p className="text-lg font-semibold">{info.title}</p>
                <p className="mt-1 text-sm">{info.text}</p>
                {suspendsAt && (
                    <p className="mt-2 text-sm font-medium">
                        Ditangguhkan pada {dateFormat.format(new Date(suspendsAt))} bila belum dibayar.
                    </p>
                )}
            </div>

            {invoice && canSeeInvoice && (
                <div className="mt-6 rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
                    <p className="text-sm font-semibold text-slate-900 dark:text-white">Invoice yang belum dibayar</p>
                    <dl className="mt-3 grid gap-2 text-sm text-slate-600 dark:text-slate-300 sm:grid-cols-3">
                        <div>
                            <dt className="text-xs uppercase text-slate-400">Nomor</dt>
                            <dd className="font-mono">{invoice.number}</dd>
                        </div>
                        <div>
                            <dt className="text-xs uppercase text-slate-400">Jumlah</dt>
                            <dd>{rupiah.format(invoice.amount)}</dd>
                        </div>
                        <div>
                            <dt className="text-xs uppercase text-slate-400">Jatuh tempo</dt>
                            <dd>{invoice.due_at ? dateFormat.format(new Date(invoice.due_at)) : "-"}</dd>
                        </div>
                    </dl>
                    <p className="mt-4 text-sm text-slate-500">
                        Bayar invoice ini lewat penyedia pembayaran PO-keun dengan mencantumkan nomor invoice di atas.
                        Langganan aktif kembali otomatis setelah pembayaran kami terima.
                    </p>
                </div>
            )}

            {!canSeeInvoice && subscription.grants === false && (
                <p className="mt-6 text-sm text-slate-500">
                    Hubungi pemilik akun bisnis Anda untuk menyelesaikan pembayaran.
                </p>
            )}
        </>
    );
}

SubscriptionShow.layout = (page) => <DashboardLayout children={page} />;
