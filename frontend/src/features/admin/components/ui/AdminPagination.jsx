import { ChevronLeft, ChevronRight } from "lucide-react";
import AdminSelect from "./AdminSelect";
import { Button } from "./Button";

export default function AdminPagination({ meta, onPage, onPageSize, label = "Users" }) {
    if (!meta) return null;
    const { current_page: page, last_page: lastPage, per_page: size, total, from, to } = meta;
    return (
        <nav
            className="athar-pagination"
            aria-label={`${label} pagination`}
        >
            <span aria-live="polite">
                Showing {from ?? 0}–{to ?? 0} of {total} {label.toLowerCase()}
            </span>
            <div className="athar-pagination-controls">
                {onPageSize && <div className="athar-page-size">
                    <span>Rows per page</span>
                    <AdminSelect
                        label="Rows per page"
                        value={size}
                        options={[10, 15, 25, 50, 100].map((number) => [number, String(number)])}
                        onChange={(value) => onPageSize(Number(value))}
                    />
                </div>}
                <Button
                    variant="outline"
                    size="icon"
                    aria-label="Previous page"
                    disabled={page <= 1}
                    onClick={() => onPage(page - 1)}
                >
                    <ChevronLeft size={18} />
                </Button>
                <span className="athar-page-count">
                    Page {page} of {lastPage}
                </span>
                <Button
                    variant="outline"
                    size="icon"
                    aria-label="Next page"
                    disabled={page >= lastPage}
                    onClick={() => onPage(page + 1)}
                >
                    <ChevronRight size={18} />
                </Button>
            </div>
        </nav>
    );
}
