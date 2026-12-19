import { errorMessage } from "./userManagement";

export const moderationModes = [["manual", "Manual"], ["assisted", "AI-Assisted"], ["automatic", "Automatic"]];

export function moderationLabel(value) {
    if (value === "provider_error") return "AI provider error";
    return value ? value[0].toUpperCase() + value.slice(1).replaceAll("_", " ") : "—";
}

export function connectionStatus(status) {
    switch (status) {
        case "connected": return { value: "active", label: "Connected" };
        case "connection_error": return { value: "failed", label: "Connection failed" };
        case "untested": return { value: "pending", label: "Key saved · Not tested" };
        default: return { value: "pending", label: "Not configured" };
    }
}

export function adminAiErrorMessage(error) {
    const { status, data } = error?.response ?? {};
    switch (data?.code) {
        case "connection_required": return "Save a Gemini API key first.";
        case "connection_rejected": return "Gemini rejected the connection. Check the key and project access.";
        case "model_unavailable": return "The selected Gemini model is unavailable.";
        case "settings_changed": return "Gemini settings changed during this request. Reopen AI Settings and try again.";
        case "quota_limited": return "Gemini quota is temporarily limited. Try again after the cooldown.";
        case "invalid_response": return "Gemini returned a result that could not be validated.";
        case "inconsistent_decision": return "Gemini returned a decision that conflicts with Athar moderation policy.";
        case "quota_cooldown": return "Analysis was paused during the Gemini quota cooldown.";
        case "attempt_expired": return "This analysis attempt expired before completion.";
        case "transport_error": return "The connection to Gemini timed out or could not be reached.";
        case "provider_error":
        case "request_error": return "Gemini is currently unavailable. Try again shortly.";
        default:
            if (data?.errors?.api_key) return "Enter a valid Gemini API key.";
            if (status === 422) return "Check your Gemini connection and settings, then try again.";
            return errorMessage(error);
    }
}

export function money(amount, currency) {
    return new Intl.NumberFormat("en-US", {
        style: "currency", currency, minimumFractionDigits: 2, maximumFractionDigits: 2,
    }).format(amount);
}
