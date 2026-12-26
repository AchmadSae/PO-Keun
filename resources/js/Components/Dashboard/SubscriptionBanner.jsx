import React from "react";
import { Link, usePage } from "@inertiajs/react";
import { IconAlertTriangle } from "@tabler/icons-react";

const dateFormat = new Intl.DateTimeFormat("id-ID", { dateStyle: "long" });

/**
 * Warning while the subscription is past_due or in grace (P6-03). Access continues as normal;
 * the banner says when the service will be suspended. The server only sends it in those states.
 */
export default function SubscriptionBanner({ compact = false }) {
    const { subscriptionWarning } = usePage().props;

    if (!subscriptionWarning) return null;

    const { suspends_at: suspendsAt, invoice, status } = subscriptionWarning;
    const when = suspendsAt ? dateFormat.format(new Date(suspendsAt)) : null;

    return (
        <div
            role="alert"
            className={`flex items-start gap-3 border border-amber-200 bg-amber-50 text-amber-800 dark:border-amber-800 dark:bg-amber-950/30 dark:text-amber-200 ${
                compact ? "px-3 py-2 text-xs" : "mb-6 rounded-2xl px-4 py-4 text-sm"
            }`}
        >
            <IconAlertTriangle size={compact ? 16 : 20} className="mt-0.5 shrink-0" />
            <p className="min-w-0 flex-1">
                <span className="font-semibold">
                    {status === "grace" ? "Masa tenggang langganan." : "Pembayaran langganan jatuh tempo."}
                </span>{" "}
                {invoice?.number && <>Invoice {invoice.number} belum dibayar. </>}
                {when ? <>Layanan akan ditangguhkan pada {when}. </> : null}
                <Link href={route("subscription.show")} className="font-semibold underline">
                    Lihat langganan
                </Link>
            </p>
        </div>
    );
}
