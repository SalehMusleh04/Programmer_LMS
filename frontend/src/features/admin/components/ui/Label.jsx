import { Label as LabelPrimitive } from "radix-ui";
import { cn } from "../../utils/cn";

export function Label({ className, ...props }) {
    return (
        <LabelPrimitive.Root
            data-slot="label"
            className={cn(
                "adm:flex adm:items-center adm:gap-2 adm:font-medium adm:select-none",
                className,
            )}
            {...props}
        />
    );
}
