import { Loader2 } from "lucide-react";
import { cn } from "../../utils/cn";

export function Spinner({ className, ...props }) {
    return (
        <Loader2
            role="status"
            aria-label="Loading"
            className={cn("adm:size-4 adm:animate-spin", className)}
            {...props}
        />
    );
}
