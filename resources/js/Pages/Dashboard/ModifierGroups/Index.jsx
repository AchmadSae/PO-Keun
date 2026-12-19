import React from "react";
import DashboardLayout from "@/Layouts/DashboardLayout";
import { Head } from "@inertiajs/react";
import Button from "@/Components/Dashboard/Button";
import {
    IconCirclePlus,
    IconDatabaseOff,
    IconPencilCog,
    IconTrash,
    IconAdjustmentsHorizontal,
} from "@tabler/icons-react";
import Table from "@/Components/Dashboard/Table";
import Pagination from "@/Components/Dashboard/Pagination";
import { useAuthorization } from "@/Utils/authorization";

export default function Index({ groups }) {
    const { can } = useAuthorization();
    const canCreate = can("modifiers-create");
    const canUpdate = can("modifiers-update");
    const canDelete = can("modifiers-delete");

    return (
        <>
            <Head title="Modifier & Add-on" />

            <div className="mb-6">
                <div className="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">
                    <div>
                        <h1 className="text-2xl font-bold text-slate-900 dark:text-white">
                            Modifier & Add-on
                        </h1>
                        <p className="text-sm text-slate-500 dark:text-slate-400">
                            {groups.total || groups.data?.length || 0} grup
                            modifier terdaftar
                        </p>
                    </div>
                    {canCreate && (
                        <Button
                            type={"link"}
                            icon={<IconCirclePlus size={18} strokeWidth={1.5} />}
                            className={
                                "bg-primary-500 hover:bg-primary-600 text-white shadow-lg shadow-primary-500/30"
                            }
                            label={"Tambah Grup Modifier"}
                            href={route("modifier-groups.create")}
                        />
                    )}
                </div>
            </div>

            {groups.data.length > 0 ? (
                <Table.Card title={"Grup Modifier"}>
                    <Table>
                        <Table.Thead>
                            <tr>
                                <Table.Th className="w-10">No</Table.Th>
                                <Table.Th>Nama Grup</Table.Th>
                                <Table.Th>Min/Maks Pilihan</Table.Th>
                                <Table.Th>Wajib</Table.Th>
                                <Table.Th>Modifier</Table.Th>
                                <Table.Th>Produk</Table.Th>
                                <Table.Th></Table.Th>
                            </tr>
                        </Table.Thead>
                        <Table.Tbody>
                            {groups.data.map((group, i) => (
                                <tr
                                    className="hover:bg-slate-50 dark:hover:bg-slate-800/50 transition-colors"
                                    key={group.id}
                                >
                                    <Table.Td className="text-center">
                                        {++i + (groups.current_page - 1) * groups.per_page}
                                    </Table.Td>
                                    <Table.Td>
                                        <p className="text-sm font-medium text-slate-800 dark:text-slate-200">
                                            {group.name}
                                        </p>
                                    </Table.Td>
                                    <Table.Td>
                                        {group.min_select} / {group.max_select}
                                    </Table.Td>
                                    <Table.Td>
                                        {group.is_required ? (
                                            <span className="rounded-full bg-warning-50 px-2 py-1 text-xs font-medium text-warning-600">
                                                Wajib
                                            </span>
                                        ) : (
                                            <span className="rounded-full bg-slate-100 px-2 py-1 text-xs font-medium text-slate-500">
                                                Opsional
                                            </span>
                                        )}
                                    </Table.Td>
                                    <Table.Td>{group.modifiers_count}</Table.Td>
                                    <Table.Td>{group.products_count}</Table.Td>
                                    <Table.Td>
                                        <div className="flex gap-2">
                                            {canUpdate && (
                                                <Button
                                                    type={"edit"}
                                                    icon={<IconPencilCog size={16} strokeWidth={1.5} />}
                                                    className={
                                                        "border bg-warning-100 border-warning-200 text-warning-600 hover:bg-warning-200 dark:bg-warning-900/50 dark:border-warning-800 dark:text-warning-400"
                                                    }
                                                    href={route("modifier-groups.edit", group.id)}
                                                />
                                            )}
                                            {canDelete && (
                                                <Button
                                                    type={"delete"}
                                                    icon={<IconTrash size={16} strokeWidth={1.5} />}
                                                    className={
                                                        "border bg-danger-100 border-danger-200 text-danger-600 hover:bg-danger-200 dark:bg-danger-900/50 dark:border-danger-800 dark:text-danger-400"
                                                    }
                                                    url={route("modifier-groups.destroy", group.id)}
                                                />
                                            )}
                                        </div>
                                    </Table.Td>
                                </tr>
                            ))}
                        </Table.Tbody>
                    </Table>
                </Table.Card>
            ) : (
                <div className="flex flex-col items-center justify-center py-16 bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800">
                    <div className="w-16 h-16 rounded-full bg-slate-100 dark:bg-slate-800 flex items-center justify-center mb-4">
                        <IconDatabaseOff size={32} className="text-slate-400" strokeWidth={1.5} />
                    </div>
                    <h3 className="text-lg font-medium text-slate-800 dark:text-slate-200 mb-1">
                        Belum Ada Grup Modifier
                    </h3>
                    <p className="text-sm text-slate-500 dark:text-slate-400 mb-4">
                        Tambahkan grup modifier pertama, misalnya "Level Gula" atau "Topping".
                    </p>
                    {canCreate && (
                        <Button
                            type={"link"}
                            icon={<IconAdjustmentsHorizontal size={18} />}
                            className={"bg-primary-500 hover:bg-primary-600 text-white"}
                            label={"Tambah Grup Modifier"}
                            href={route("modifier-groups.create")}
                        />
                    )}
                </div>
            )}

            {groups.last_page !== 1 && <Pagination links={groups.links} />}
        </>
    );
}

Index.layout = (page) => <DashboardLayout children={page} />;
