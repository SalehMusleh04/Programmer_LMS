import { Routes, Route } from "react-router-dom";
import "../styles/tailwind.css";

export default function AdminRoutes() {
    return (
        <Routes>
            <Route
                index
                element={<h1>Admin Dashboard</h1>}
            />
        </Routes>
    );
}
