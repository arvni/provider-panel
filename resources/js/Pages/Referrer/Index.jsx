import React, { useState } from "react";
import { Link, router } from "@inertiajs/react";
import {
    Chip,
    Pagination,
    Paper,
    Stack,
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableRow,
    TextField,
    Typography,
} from "@mui/material";
import AuthenticatedLayout from "@/Layouts/AuthenticatedLayout";

const breadcrumbs = [{ title: "Centers & Teams", link: null, icon: null }];

function Index({ referrers, search }) {
    const [query, setQuery] = useState(search ?? "");

    const submitSearch = (e) => {
        e.preventDefault();
        router.get(route("admin.referrers.index"), { search: query }, { preserveState: true });
    };
    const goToPage = (_, page) =>
        router.get(
            route("admin.referrers.index"),
            { search: query, page },
            { preserveState: true }
        );

    return (
        <Paper sx={{ p: 2 }}>
            <Stack direction="row" justifyContent="space-between" alignItems="center" mb={2}>
                <Typography variant="h6">Centers & Teams</Typography>
                <form onSubmit={submitSearch}>
                    <TextField
                        size="small"
                        label="Search name, email or id"
                        value={query}
                        onChange={(e) => setQuery(e.target.value)}
                    />
                </form>
            </Stack>
            <Table size="small">
                <TableHead>
                    <TableRow>
                        <TableCell>LIS id</TableCell>
                        <TableCell>Center</TableCell>
                        <TableCell>Owner</TableCell>
                        <TableCell align="right">Users (active)</TableCell>
                        <TableCell>Status</TableCell>
                    </TableRow>
                </TableHead>
                <TableBody>
                    {referrers.data.map((referrer) => (
                        <TableRow key={referrer.id} hover>
                            <TableCell>{referrer.id}</TableCell>
                            <TableCell>
                                <Link href={route("admin.referrers.show", referrer.id)}>
                                    {referrer.name}
                                </Link>
                            </TableCell>
                            <TableCell>{referrer.owner?.name ?? "-"}</TableCell>
                            <TableCell align="right">
                                {referrer.users_count} ({referrer.active_users_count})
                            </TableCell>
                            <TableCell>
                                <Chip
                                    size="small"
                                    label={referrer.active ? "Active" : "Off in LIS"}
                                    color={referrer.active ? "success" : "default"}
                                />
                            </TableCell>
                        </TableRow>
                    ))}
                    {referrers.data.length === 0 && (
                        <TableRow>
                            <TableCell colSpan={5}>No centers found.</TableCell>
                        </TableRow>
                    )}
                </TableBody>
            </Table>
            {referrers.last_page > 1 && (
                <Stack alignItems="center" mt={2}>
                    <Pagination
                        count={referrers.last_page}
                        page={referrers.current_page}
                        onChange={goToPage}
                    />
                </Stack>
            )}
        </Paper>
    );
}

Index.layout = (page) => (
    <AuthenticatedLayout auth={page.props.auth} breadcrumbs={breadcrumbs}>
        {page}
    </AuthenticatedLayout>
);

export default Index;
