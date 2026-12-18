import { useCallback, useState } from "react";
import { Dialog } from "radix-ui";
import { X } from "lucide-react";
import useAdminPortal from "../../hooks/useAdminPortal";
import useAdminRequest from "../../hooks/useAdminRequest";
import { getApplicationCv } from "../../services/instructorApplicationsApi";
import { cvObjectUrl } from "../../utils/instructorApplications";
import AdminDataState from "../ui/AdminDataState";

function CvPreview({ id }) {
    const [revision, setRevision] = useState(0);
    const load = useCallback(async (signal) => {
        void revision;
        return cvObjectUrl(await getApplicationCv(id, signal), signal);
    }, [id, revision]);
    const file = useAdminRequest(load);
    return <>
        <AdminDataState loading={file.loading} loadingLabel="Loading CV" error={file.error}
            errorText={file.error?.response ? undefined : file.error?.message}
            retry={() => setRevision((value) => value + 1)} />
        {file.data && <>
            <a href={file.data} download={`application-${id}-cv.pdf`}>Download PDF</a>
            {navigator.pdfViewerEnabled ? <iframe title="CV PDF preview" src={file.data} />
                : <p>Download the PDF to view it on this device.</p>}
        </>}
    </>;
}

export default function ApplicationCvDialog({ id, open, onClose, trigger }) {
    const container = useAdminPortal();
    if (!container) return null;
    return <Dialog.Root open={open} onOpenChange={(next) => { if (!next) onClose(); }}>
        <Dialog.Portal container={container}>
            <Dialog.Overlay className="athar-overlay athar-confirm-overlay" />
            <Dialog.Content className="athar-confirm athar-cv-dialog" onCloseAutoFocus={(event) => {
                event.preventDefault();
                trigger.current?.focus();
            }}>
                <header className="athar-sheet-header">
                    <Dialog.Title>CV preview</Dialog.Title>
                    <Dialog.Description className="admin-visually-hidden">View or download the applicant’s CV.</Dialog.Description>
                    <Dialog.Close asChild><button type="button" className="athar-icon-button" aria-label="Close CV preview"><X size={22} /></button></Dialog.Close>
                </header>
                <div className="athar-sheet-body">{open && <CvPreview id={id} />}</div>
            </Dialog.Content>
        </Dialog.Portal>
    </Dialog.Root>;
}
