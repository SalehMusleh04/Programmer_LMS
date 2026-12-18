import { tableFeatures, useTable } from "@tanstack/react-table";

const features = tableFeatures({});

// Laravel owns filtering and pagination; TanStack renders only the returned page.
export default function AdminDataTable({ data, columns, selectedId, onOpen, caption }) {
    const table = useTable({ features, columns, data, getRowId: (row) => String(row.id) });

    return (
        <div className="athar-table-scroll" tabIndex={0} role="region" aria-label={caption}>
            <table className="athar-data-table">
                <caption className="admin-visually-hidden">{caption}</caption>
                <thead>
                    {table.getHeaderGroups().map((group) => (
                        <tr key={group.id}>
                            {group.headers.map((header) => (
                                <th key={header.id} scope="col">
                                    {!header.isPlaceholder && <table.FlexRender header={header} />}
                                </th>
                            ))}
                        </tr>
                    ))}
                </thead>
                <tbody>
                    {table.getRowModel().rows.map((row) => (
                        <tr key={row.id} data-selected={row.id === String(selectedId)} onClick={() => onOpen(row.original.id)}>
                            {row.getAllCells().map((cell) => (
                                <td key={cell.id}><table.FlexRender cell={cell} /></td>
                            ))}
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}
