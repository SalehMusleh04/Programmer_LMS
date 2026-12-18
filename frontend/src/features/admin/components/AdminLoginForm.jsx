import { useState } from "react";
import { useDispatch, useSelector } from "react-redux";
import { useNavigate } from "react-router-dom";
import { useForm } from "react-hook-form";
import { z } from "zod";

import { Mail, LockKeyhole, Eye, EyeOff, ArrowRight, CircleAlert } from "lucide-react";

import { adminLogin } from "../../../store/authSlice";

import { Button } from "./ui/Button";
import { Input } from "./ui/Input";
import { Label } from "./ui/Label";
import { Alert, AlertDescription } from "./ui/Alert";
import { Spinner } from "./ui/Spinner";

const loginSchema = z.object({
    email: z.string().trim().email("Enter a valid email address."),
    password: z.string().min(1, "Password is required."),
});

export default function AdminLoginForm() {
    const dispatch = useDispatch();
    const navigate = useNavigate();

    const loading = useSelector((state) => state.auth.loading);

    const [showPassword, setShowPassword] = useState(false);
    const [loginError, setLoginError] = useState("");

    const {
        register,
        handleSubmit,
        setError,
        formState: { errors, isSubmitting },
    } = useForm({
        defaultValues: {
            email: "",
            password: "",
        },
    });

    const busy = loading || isSubmitting;

    async function onSubmit(values) {
        setLoginError("");

        const validation = loginSchema.safeParse(values);

        if (!validation.success) {
            validation.error.issues.forEach((issue) => {
                setError(issue.path[0], {
                    type: "validation",
                    message: issue.message,
                });
            });

            return;
        }

        try {
            const result = await dispatch(adminLogin(validation.data)).unwrap();

            if (result.user?.role === "admin") {
                navigate("/admin", { replace: true });
            } else {
                setLoginError("Administrator access is required.");
            }
        } catch {
            setLoginError("Unable to sign in. Check your credentials or try again later.");
        }
    }

    return (
        <form
            noValidate
            onSubmit={handleSubmit(onSubmit)}
            className="admin-login-form"
            aria-busy={busy}
        >
            {loginError && (
                <Alert variant="destructive">
                    <CircleAlert
                        size={20}
                        aria-hidden="true"
                    />
                    <AlertDescription>{loginError}</AlertDescription>
                </Alert>
            )}

            <div className="adm:flex adm:flex-col adm:gap-2">
                <Label
                    htmlFor="admin-email"
                    className="adm:text-[13px]"
                >
                    Email address
                </Label>

                <div className="adm:relative">
                    <Mail
                        size={18}
                        aria-hidden="true"
                        className="adm:pointer-events-none adm:absolute adm:top-1/2 adm:left-3 adm:-translate-y-1/2 adm:text-[var(--adm-muted)]"
                    />

                    <Input
                        id="admin-email"
                        type="email"
                        autoComplete="username"
                        placeholder="admin@example.com"
                        className="adm:h-12 adm:pl-10"
                        disabled={busy}
                        required
                        aria-invalid={Boolean(errors.email)}
                        aria-describedby={errors.email ? "admin-email-error" : undefined}
                        {...register("email")}
                    />
                </div>

                {errors.email && (
                    <p
                        id="admin-email-error"
                        className="adm:m-0 adm:text-sm"
                        role="alert"
                    >
                        {errors.email.message}
                    </p>
                )}
            </div>

            <div className="adm:flex adm:flex-col adm:gap-2">
                <Label
                    htmlFor="admin-password"
                    className="adm:text-[13px]"
                >
                    Password
                </Label>

                <div className="adm:relative">
                    <LockKeyhole
                        size={18}
                        aria-hidden="true"
                        className="adm:pointer-events-none adm:absolute adm:top-1/2 adm:left-3 adm:-translate-y-1/2 adm:text-[var(--adm-muted)]"
                    />

                    <Input
                        id="admin-password"
                        type={showPassword ? "text" : "password"}
                        autoComplete="current-password"
                        placeholder="Enter your password"
                        className="adm:h-12 adm:pr-12 adm:pl-10"
                        disabled={busy}
                        required
                        aria-invalid={Boolean(errors.password)}
                        aria-describedby={errors.password ? "admin-password-error" : undefined}
                        {...register("password")}
                    />

                    <button
                        type="button"
                        onClick={() => setShowPassword((previous) => !previous)}
                        aria-label={showPassword ? "Hide password" : "Show password"}
                        className="adm:absolute adm:top-1/2 adm:right-2 adm:flex adm:size-8 adm:-translate-y-1/2 adm:items-center adm:justify-center adm:border-0 adm:bg-transparent adm:text-[var(--adm-muted)]"
                    >
                        {showPassword ? (
                            <EyeOff
                                size={18}
                                aria-hidden="true"
                            />
                        ) : (
                            <Eye
                                size={18}
                                aria-hidden="true"
                            />
                        )}
                    </button>
                </div>

                {errors.password && (
                    <p
                        id="admin-password-error"
                        className="adm:m-0 adm:text-sm"
                        role="alert"
                    >
                        {errors.password.message}
                    </p>
                )}
            </div>

            <Button
                type="submit"
                size="lg"
                disabled={busy}
                className="admin-sign-in-button"
            >
                <span className="admin-sign-in-icon">
                    {busy ? (
                        <Spinner aria-hidden="true" />
                    ) : (
                        <ArrowRight
                            size={18}
                            aria-hidden="true"
                        />
                    )}
                </span>

                <span className="admin-sign-in-label">{busy ? "Signing in..." : "Sign in"}</span>
            </Button>
        </form>
    );
}
