import { useDispatch, useSelector } from "react-redux";
import { Navigate, Outlet } from "react-router-dom";
import { Spinner } from "../components/ui/Spinner";
import { fetchMe } from "../../../store/authSlice";

export default function AdminProtectedRoute() {
    const dispatch = useDispatch();
    const { user, token, sessionStatus, sessionError } = useSelector((state) => state.auth);

    if (!token) {
        return (
            <Navigate
                to="/admin/login"
                replace
            />
        );
    }

    if (!user && sessionStatus === "error") {
        return <div className="session-error" role="alert"><p>{sessionError}</p><button type="button" onClick={() => dispatch(fetchMe())}>Try again</button></div>;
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
