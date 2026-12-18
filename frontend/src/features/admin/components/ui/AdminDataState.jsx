import { AlertCircle, Inbox } from "lucide-react";
import { Button } from "./Button";
import { errorMessage } from "../../utils/userManagement";

export default function AdminDataState({ loading, error, empty, retry, onReset, message, loadingLabel = "Loading users", errorText }) {
    if (loading) return <div className="athar-skeletons" role="status" aria-label={loadingLabel}>{Array.from({ length: 5 }, (_, i) => <div className="athar-skeleton" key={i} />)}</div>;
    if (error) return <div className="athar-state" role="alert"><AlertCircle size={26} /><strong>Unable to load data</strong><span>{errorText || errorMessage(error)}</span><Button variant="outline" onClick={retry}>Try again</Button></div>;
    if (empty) return <div className="athar-state"><Inbox size={30} /><strong>{message || "No users found"}</strong>{onReset && <Button variant="outline" onClick={onReset}>Clear filters</Button>}</div>;
    return null;
}
