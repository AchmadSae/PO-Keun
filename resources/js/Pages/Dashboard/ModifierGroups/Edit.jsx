import React from "react";
import DashboardLayout from "@/Layouts/DashboardLayout";
import Form from "./Form";

export default function Edit({ group, products = [] }) {
    return <Form mode="edit" group={group} products={products} />;
}

Edit.layout = (page) => <DashboardLayout children={page} />;
