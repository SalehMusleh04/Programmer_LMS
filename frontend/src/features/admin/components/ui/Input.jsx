import { cn } from "../../utils/cn";

export function Input({ className, type = "text", ...props }) {
    return (
        <input
            type={type}
            data-slot="input"
            className={cn(
                "adm:h-11 adm:w-full adm:min-w-0 adm:rounded-lg adm:border adm:border-solid adm:border-[var(--adm-input-border)] adm:bg-[var(--adm-surface)] adm:px-3 adm:text-[var(--adm-foreground)] adm:placeholder:text-[var(--adm-muted)] adm:transition-colors adm:hover:border-[var(--adm-border)] adm:focus:border-[var(--adm-info)] adm:disabled:opacity-50 adm:aria-invalid:border-[var(--adm-danger)]",
                className,
            )}
            {...props}
        />
    );
}
