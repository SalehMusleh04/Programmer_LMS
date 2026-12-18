import { cn } from "../../utils/cn";

export function Card({ className, ...props }) {
    return (
        <div
            data-slot="card"
            className={cn(
                "adm:flex adm:flex-col adm:gap-6 adm:rounded-xl adm:border adm:border-solid adm:border-[var(--adm-border)] adm:bg-[var(--adm-surface)] adm:py-6 adm:text-[var(--adm-foreground)]",
                className,
            )}
            {...props}
        />
    );
}

export function CardHeader({ className, ...props }) {
    return (
        <div
            data-slot="card-header"
            className={cn("adm:flex adm:flex-col adm:gap-2 adm:px-6", className)}
            {...props}
        />
    );
}

export function CardTitle({ className, ...props }) {
    return (
        <h2
            data-slot="card-title"
            className={cn("adm:text-xl adm:font-semibold", className)}
            {...props}
        />
    );
}

export function CardDescription({ className, ...props }) {
    return (
        <p
            data-slot="card-description"
            className={cn("adm:m-0 adm:text-sm adm:text-[var(--adm-muted)]", className)}
            {...props}
        />
    );
}

export function CardContent({ className, ...props }) {
    return (
        <div
            data-slot="card-content"
            className={cn("adm:px-6", className)}
            {...props}
        />
    );
}

export function CardFooter({ className, ...props }) {
    return (
        <div
            data-slot="card-footer"
            className={cn("adm:flex adm:items-center adm:px-6", className)}
            {...props}
        />
    );
}
