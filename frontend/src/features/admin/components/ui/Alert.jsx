import { cva } from "class-variance-authority";
import { cn } from "../../utils/cn";

const alertVariants = cva(
    "adm:flex adm:w-full adm:items-start adm:gap-3 adm:rounded-lg adm:border adm:border-solid adm:px-4 adm:py-3",
    {
        variants: {
            variant: {
                default: "adm:border-[var(--adm-border)] adm:text-[var(--adm-foreground)]",
                destructive: "adm:border-[var(--adm-danger)] adm:text-[var(--adm-foreground)]",
            },
        },
        defaultVariants: {
            variant: "default",
        },
    },
);

export function Alert({ className, variant, ...props }) {
    return (
        <div
            data-slot="alert"
            role="alert"
            className={cn(alertVariants({ variant }), className)}
            {...props}
        />
    );
}

export function AlertTitle({ className, ...props }) {
    return (
        <div
            data-slot="alert-title"
            className={cn("adm:font-semibold", className)}
            {...props}
        />
    );
}

export function AlertDescription({ className, ...props }) {
    return (
        <div
            data-slot="alert-description"
            className={cn("adm:text-sm", className)}
            {...props}
        />
    );
}
