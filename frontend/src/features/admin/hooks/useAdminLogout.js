import { useRef, useState } from "react";
import { useDispatch } from "react-redux";
import { useNavigate } from "react-router-dom";

import { logout } from "../../../store/authSlice";

export default function useAdminLogout() {
    const dispatch = useDispatch();
    const navigate = useNavigate();

    const [isLoggingOut, setIsLoggingOut] = useState(false);
    const logoutLock = useRef(false);

    async function handleLogout() {
        if (logoutLock.current) return;

        logoutLock.current = true;
        setIsLoggingOut(true);

        try {
            await dispatch(logout()).unwrap();
        } catch {
            window.alert(
                "You have been signed out locally, but server logout could not be confirmed.",
            );
        } finally {
            logoutLock.current = false;
            setIsLoggingOut(false);

            navigate("/admin/login", {
                replace: true,
            });
        }
    }

    return {
        handleLogout,
        isLoggingOut,
    };
}
