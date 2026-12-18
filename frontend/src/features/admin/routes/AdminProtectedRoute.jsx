import { useSelector } from "react-redux";
import { Navigate, Outlet } from "react-router-dom";
import { Spinner } from "../components/ui/Spinner";

export default function AdminProtectedRoute() {
    const { user, token } = useSelector((state) => state.auth);

    if (!token) {
        return (
            <Navigate
                to="/admin/login"
                replace
            />
        );
    }

    if (!user) {
        return (
            <div className="adm:flex adm:min-h-screen adm:items-center adm:justify-center">
                <Spinner className="adm:size-8" />
            </div>
        );
    }

    if (user.role !== "admin") {
        return (
            <Navigate
                to="/"
                replace
            />
        );
    }

    return <Outlet />;
}
