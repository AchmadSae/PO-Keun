import React from "react";
import DashboardLayout from "@/Layouts/DashboardLayout";
import Form from "./Form";

export default function Create({ products = [] }) {
    return <Form mode="create" products={products} />;
}

Create.layout = (page) => <DashboardLayout children={page} />;
