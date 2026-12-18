import { cva } from "class-variance-authority";
import { Slot } from "radix-ui";
import { cn } from "../../utils/cn";

const buttonVariants = cva(
    "adm:inline-flex adm:items-center adm:justify-center adm:gap-2 adm:rounded-md adm:border adm:border-solid adm:font-medium adm:whitespace-nowrap adm:transition-colors adm:disabled:opacity-50 adm:disabled:cursor-not-allowed",
    {
        variants: {
            variant: {
                default:
                    "adm:border-transparent adm:bg-[var(--adm-primary)] adm:text-[var(--adm-primary-foreground)] adm:hover:brightness-95",
                outline:
                    "adm:border-[var(--adm-border)] adm:bg-transparent adm:text-[var(--adm-foreground)]",
                ghost: "adm:border-transparent adm:bg-transparent adm:text-[var(--adm-foreground)] adm:hover:bg-[var(--adm-background)]",
                destructive: "adm:border-transparent adm:bg-[var(--adm-danger)] adm:text-white",
            },
            size: {
                default: "adm:h-10 adm:px-4",
                sm: "adm:h-8 adm:px-3",
                lg: "adm:h-12 adm:px-6",
                icon: "adm:size-10",
            },
        },
        defaultVariants: {
            variant: "default",
            size: "default",
        },
    },
);

export function Button({ className, variant, size, asChild = false, type = "button", ...props }) {
    const Component = asChild ? Slot.Root : "button";

    return (
        <Component
            data-slot="button"
            {...(!asChild ? { type } : {})}
            className={cn(buttonVariants({ variant, size }), className)}
            {...props}
        />
    );
}
