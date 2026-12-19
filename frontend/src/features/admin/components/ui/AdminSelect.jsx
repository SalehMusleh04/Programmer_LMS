import { Select } from "radix-ui";
import { Check, ChevronDown, ChevronUp } from "lucide-react";
import useAdminPortal from "../../hooks/useAdminPortal";

const EMPTY_OPTION = "__all__";

export default function AdminSelect({ label, value, options, onChange, disabled = false, portalContainer, collisionBoundary }) {
    const container = useAdminPortal();
    return (
        <Select.Root
            value={String(value) || EMPTY_OPTION}
            onValueChange={(next) => onChange(next === EMPTY_OPTION ? "" : next)}
            disabled={disabled}
        >
            <Select.Trigger
                className="athar-field-trigger"
                aria-label={label}
            >
                <Select.Value />
                <Select.Icon asChild>
                    <ChevronDown
                        size={16}
                        aria-hidden="true"
                    />
                </Select.Icon>
            </Select.Trigger>
            <Select.Portal container={portalContainer ?? container}>
                <Select.Content
                    position="popper"
                    sideOffset={6}
                    collisionPadding={12}
                    collisionBoundary={collisionBoundary}
                    className="athar-select-content"
                    align="start"
                >
                    <Select.ScrollUpButton className="athar-select-scroll">
                        <ChevronUp size={16} />
                    </Select.ScrollUpButton>
                    <Select.Viewport>
                        {options.map(([key, text]) => (
                            <Select.Item
                                key={key}
                                value={String(key) || EMPTY_OPTION}
                                className="athar-select-option"
                            >
                                <Select.ItemText>{text}</Select.ItemText>
                                <Select.ItemIndicator>
                                    <Check
                                        size={16}
                                        aria-hidden="true"
                                    />
                                </Select.ItemIndicator>
                            </Select.Item>
                        ))}
                    </Select.Viewport>
                    <Select.ScrollDownButton className="athar-select-scroll">
                        <ChevronDown size={16} />
                    </Select.ScrollDownButton>
                </Select.Content>
            </Select.Portal>
        </Select.Root>
    );
}
