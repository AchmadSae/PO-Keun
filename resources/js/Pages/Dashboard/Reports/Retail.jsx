import React, { useEffect, useState } from "react";
import { Head, router } from "@inertiajs/react";
import DashboardLayout from "@/Layouts/DashboardLayout";
import ReportScopeFilter from "@/Components/Dashboard/ReportScopeFilter";
import InputSelect from "@/Components/Dashboard/InputSelect";
import Table from "@/Components/Dashboard/Table";
import Pagination from "@/Components/Dashboard/Pagination";
import {
    IconBuildingStore,
    IconCoin,
    IconDatabaseOff,
    IconFilter,
    IconPercentage,
    IconReceipt2,
    IconSearch,
    IconTruckReturn,
    IconX,
} from "@tabler/icons-react";

const SummaryCard = ({ icon, title, value, description, gradient }) => (
    <div
        className={`relative overflow-hidden rounded-2xl p-5 bg-gradient-to-br ${gradient} text-white shadow-lg`}
    >
        <div className="absolute top-0 right-0 w-24 h-24 opacity-20">
            {React.cloneElement(icon, {
                size: 96,
                strokeWidth: 0.5,
                className: "transform translate-x-4 -translate-y-4",
            })}
        </div>
        <div className="relative z-10">
            <div className="flex items-center gap-2 mb-2">
                <div className="p-2 rounded-xl bg-white/20">
                    {React.cloneElement(icon, { size: 18 })}
                </div>
                <span className="text-sm font-medium opacity-90">{title}</span>
            </div>
            <p className="text-2xl font-bold">{value}</p>
            <p className="text-sm opacity-80 mt-1">{description}</p>
        </div>
    </div>
);

const defaultFilters = {
    start_date: "",
    end_date: "",
    category_id: "",
    search: "",
    outlet: "",
    business_profile: "",
};

const formatCurrency = (value = 0) =>
    new Intl.NumberFormat("id-ID", {
        style: "currency",
        currency: "IDR",
        minimumFractionDigits: 0,
    }).format(value);

export default function RetailReport({
    filters,
    categories,
    reportScope,
    summary,
    skuRows,
    outletComparison,
}) {
    const [showFilters, setShowFilters] = useState(false);
    const [filterData, setFilterData] = useState({ ...defaultFilters, ...filters });
    const [selectedCategory, setSelectedCategory] = useState(null);

    useEffect(() => {
        setFilterData({ ...defaultFilters, ...filters });
        setSelectedCategory(
            categories.find((c) => String(c.id) === String(filters.category_id)) || null
        );
    }, [filters, categories]);

    const handleChange = (field, value) =>
        setFilterData((prev) => ({ ...prev, [field]: value }));

    const applyFilters = (e) => {
        e.preventDefault();
        router.get(route("reports.retail.index"), filterData, {
            preserveState: true,
            preserveScroll: true,
        });
        setShowFilters(false);
    };

    const resetFilters = () => {
        setFilterData(defaultFilters);
        setSelectedCategory(null);
        router.get(route("reports.retail.index"), defaultFilters, {
            replace: true,
            preserveScroll: true,
        });
    };

    const rows = skuRows?.data ?? [];
    const links = skuRows?.links ?? [];

    const hasActiveFilters =
        filterData.start_date ||
        filterData.end_date ||
        filterData.category_id ||
        filterData.search;

    const stats = {
        revenue_total: summary?.revenue_total ?? 0,
        profit_total: summary?.profit_total ?? 0,
        margin_percentage: summary?.margin_percentage ?? 0,
        items_sold: summary?.items_sold ?? 0,
        returns_count: summary?.returns_count ?? 0,
        return_value: summary?.return_value ?? 0,
        return_rate_percentage: summary?.return_rate_percentage ?? 0,
    };

    const summaryCards = [
        {
            title: "Total Penjualan",
            value: formatCurrency(stats.revenue_total),
            description: `${stats.items_sold} item terjual`,
            icon: <IconReceipt2 />,
            gradient: "from-primary-500 to-primary-700",
        },
        {
            title: "Total Margin",
            value: formatCurrency(stats.profit_total),
            description: `${stats.margin_percentage}% dari penjualan`,
            icon: <IconCoin />,
            gradient: "from-success-500 to-success-700",
        },
        {
            title: "Retur",
            value: `${stats.returns_count} retur`,
            description: formatCurrency(stats.return_value),
            icon: <IconTruckReturn />,
            gradient: "from-danger-500 to-danger-600",
        },
        {
            title: "Rate Retur",
            value: `${stats.return_rate_percentage}%`,
            description: "dari item terjual",
            icon: <IconPercentage />,
            gradient: "from-warning-500 to-warning-600",
        },
    ];

    return (
        <>
            <Head title="Laporan Retail" />

            <div className="space-y-6">
                <div className="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">
                    <div>
                        <h1 className="text-2xl font-bold text-slate-900 dark:text-white flex items-center gap-2">
                            <IconBuildingStore size={28} className="text-primary-500" />
                            Laporan Retail
                        </h1>
                        <p className="text-sm text-slate-500 dark:text-slate-400">
                            Penjualan, margin, dan retur per SKU/varian
                        </p>
                    </div>
                    <button
                        onClick={() => setShowFilters(!showFilters)}
                        className={`inline-flex items-center gap-2 px-4 py-2.5 rounded-xl border text-sm font-medium transition-colors ${
                            showFilters || hasActiveFilters
                                ? "bg-primary-50 border-primary-200 text-primary-700 dark:bg-primary-950/50 dark:border-primary-800 dark:text-primary-400"
                                : "bg-white border-slate-200 text-slate-700 hover:bg-slate-50 dark:bg-slate-900 dark:border-slate-700 dark:text-slate-300"
                        }`}
                    >
                        <IconFilter size={18} />
                        <span>Filter</span>
                        {hasActiveFilters && (
                            <span className="w-2 h-2 rounded-full bg-primary-500"></span>
                        )}
                    </button>
                </div>

                <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    {summaryCards.map((card) => (
                        <SummaryCard key={card.title} {...card} />
                    ))}
                </div>

                {showFilters && (
                    <div className="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 p-5 animate-slide-up">
                        <form onSubmit={applyFilters}>
                            <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-5">
                                <div>
                                    <label className="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-2">
                                        Tanggal Mulai
                                    </label>
                                    <input
                                        type="date"
                                        value={filterData.start_date}
                                        onChange={(e) => handleChange("start_date", e.target.value)}
                                        className="w-full h-11 px-4 rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-slate-800 dark:text-slate-200 focus:ring-2 focus:ring-primary-500/20 focus:border-primary-500 transition-all"
                                    />
                                </div>
                                <div>
                                    <label className="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-2">
                                        Tanggal Akhir
                                    </label>
                                    <input
                                        type="date"
                                        value={filterData.end_date}
                                        onChange={(e) => handleChange("end_date", e.target.value)}
                                        className="w-full h-11 px-4 rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-slate-800 dark:text-slate-200 focus:ring-2 focus:ring-primary-500/20 focus:border-primary-500 transition-all"
                                    />
                                </div>
                                <div>
                                    <label className="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-2">
                                        Cari SKU/Produk
                                    </label>
                                    <input
                                        type="text"
                                        placeholder="Nama, SKU, atau barcode"
                                        value={filterData.search}
                                        onChange={(e) => handleChange("search", e.target.value)}
                                        className="w-full h-11 px-4 rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-slate-800 dark:text-slate-200 placeholder-slate-400 focus:ring-2 focus:ring-primary-500/20 focus:border-primary-500 transition-all"
                                    />
                                </div>
                                <InputSelect
                                    label="Kategori"
                                    data={categories}
                                    selected={selectedCategory}
                                    setSelected={(v) => {
                                        setSelectedCategory(v);
                                        handleChange("category_id", v ? String(v.id) : "");
                                    }}
                                    placeholder="Semua kategori"
                                    searchable
                                    displayKey="name"
                                />
                                <ReportScopeFilter
                                    data={filterData}
                                    onChange={handleChange}
                                    options={reportScope}
                                />
                            </div>
                            <div className="flex justify-end gap-2 mt-4">
                                {hasActiveFilters && (
                                    <button
                                        type="button"
                                        onClick={resetFilters}
                                        className="px-4 py-2.5 rounded-xl border border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-400 hover:bg-slate-100 transition-colors"
                                    >
                                        <IconX size={18} />
                                    </button>
                                )}
                                <button
                                    type="submit"
                                    className="inline-flex items-center gap-2 px-6 py-2.5 rounded-xl bg-primary-500 hover:bg-primary-600 text-white font-medium transition-colors"
                                >
                                    <IconSearch size={18} />
                                    Terapkan
                                </button>
                            </div>
                        </form>
                    </div>
                )}

                {outletComparison && outletComparison.length > 0 && (
                    <Table.Card title="Perbandingan Outlet">
                        <Table>
                            <Table.Thead>
                                <tr>
                                    <Table.Th>Outlet</Table.Th>
                                    <Table.Th>Transaksi</Table.Th>
                                    <Table.Th>Penjualan</Table.Th>
                                    <Table.Th>Margin</Table.Th>
                                    <Table.Th>Retur</Table.Th>
                                    <Table.Th>Nilai Retur</Table.Th>
                                </tr>
                            </Table.Thead>
                            <Table.Tbody>
                                {outletComparison.map((row) => (
                                    <tr
                                        key={row.outlet_id}
                                        className="transition-colors hover:bg-slate-50 dark:hover:bg-slate-800/50"
                                    >
                                        <Table.Td className="font-medium">{row.outlet_name || "-"}</Table.Td>
                                        <Table.Td>{row.orders_count}</Table.Td>
                                        <Table.Td>{formatCurrency(row.revenue_total)}</Table.Td>
                                        <Table.Td className="text-success-600 dark:text-success-400 font-semibold">
                                            {formatCurrency(row.profit_total)} ({row.margin_percentage}%)
                                        </Table.Td>
                                        <Table.Td>{row.returns_count}</Table.Td>
                                        <Table.Td className="text-danger-600 dark:text-danger-400">
                                            {formatCurrency(row.return_value)}
                                        </Table.Td>
                                    </tr>
                                ))}
                            </Table.Tbody>
                        </Table>
                    </Table.Card>
                )}

                <Table.Card title="Per SKU & Varian">
                    <Table>
                        <Table.Thead>
                            <tr>
                                <Table.Th>SKU/Barcode</Table.Th>
                                <Table.Th>Produk</Table.Th>
                                <Table.Th>Kategori</Table.Th>
                                <Table.Th>Stok</Table.Th>
                                <Table.Th>Qty Terjual</Table.Th>
                                <Table.Th>Penjualan</Table.Th>
                                <Table.Th>Margin</Table.Th>
                                <Table.Th>Qty Diretur</Table.Th>
                                <Table.Th>Nilai Retur</Table.Th>
                                <Table.Th>Rate Retur</Table.Th>
                            </tr>
                        </Table.Thead>
                        <Table.Tbody>
                            {rows.length > 0 ? (
                                rows.map((row, index) => (
                                    <tr
                                        key={`${row.product_id}-${row.product_variant_id ?? "base"}-${index}`}
                                        className="transition-colors hover:bg-slate-50 dark:hover:bg-slate-800/50"
                                    >
                                        <Table.Td>
                                            <p className="font-medium text-slate-800 dark:text-slate-200">{row.sku || "-"}</p>
                                            <p className="text-xs text-slate-500">{row.barcode || "-"}</p>
                                        </Table.Td>
                                        <Table.Td>{row.title}</Table.Td>
                                        <Table.Td>{row.category_name || "-"}</Table.Td>
                                        <Table.Td>{row.current_stock}</Table.Td>
                                        <Table.Td>{row.qty_sold}</Table.Td>
                                        <Table.Td>{formatCurrency(row.revenue_total)}</Table.Td>
                                        <Table.Td className="text-success-600 dark:text-success-400 font-semibold">
                                            {formatCurrency(row.profit_total)} ({row.margin_percentage}%)
                                        </Table.Td>
                                        <Table.Td>{row.qty_returned}</Table.Td>
                                        <Table.Td className="text-danger-600 dark:text-danger-400">
                                            {formatCurrency(row.return_value)}
                                        </Table.Td>
                                        <Table.Td>{row.return_rate_percentage}%</Table.Td>
                                    </tr>
                                ))
                            ) : (
                                <Table.Empty
                                    colSpan={10}
                                    message={
                                        <div className="text-slate-500 dark:text-slate-400">
                                            Tidak ada data penjualan sesuai filter.
                                        </div>
                                    }
                                >
                                    <div className="mx-auto mb-3 flex h-16 w-16 items-center justify-center rounded-full bg-slate-100 dark:bg-slate-800">
                                        <IconDatabaseOff size={28} className="text-slate-400" />
                                    </div>
                                </Table.Empty>
                            )}
                        </Table.Tbody>
                    </Table>
                </Table.Card>

                {links.length > 3 && <Pagination links={links} />}
            </div>
        </>
    );
}

RetailReport.layout = (page) => <DashboardLayout children={page} />;
