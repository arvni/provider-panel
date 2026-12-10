import React, { useState } from "react";
import { router, useForm } from "@inertiajs/react";
import {
    Alert,
    Autocomplete,
    Button,
    Chip,
    Dialog,
    DialogActions,
    DialogContent,
    DialogTitle,
    Paper,
    Stack,
    Switch,
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableRow,
    TextField,
    Tooltip,
    Typography,
} from "@mui/material";
import PersonAddIcon from "@mui/icons-material/PersonAdd";
import AuthenticatedLayout from "@/Layouts/AuthenticatedLayout";
import LoadingButton from "@/Components/LoadingButton.jsx";

function InviteDialog({ referrer, roles, open, onClose }) {
    const { data, setData, post, processing, errors, reset } = useForm({
        name: "",
        email: "",
        mobile: "",
        roles: [],
    });

    const submit = () =>
        post(route("admin.referrers.users.store", referrer.id), {
            preserveScroll: true,
            onSuccess: () => {
                reset();
                onClose();
            },
        });

    return (
        <Dialog open={open} onClose={onClose} fullWidth maxWidth="sm">
            <DialogTitle>Invite a user to {referrer.name}</DialogTitle>
            <DialogContent>
                <Stack spacing={2} mt={1}>
                    <TextField
                        label="Name"
                        value={data.name}
                        onChange={(e) => setData("name", e.target.value)}
                        error={Boolean(errors.name)}
                        helperText={errors.name}
                        required
                    />
                    <TextField
                        label="Email"
                        type="email"
                        value={data.email}
                        onChange={(e) => setData("email", e.target.value)}
                        error={Boolean(errors.email)}
                        helperText={errors.email ?? "They sign in with this email."}
                        required
                    />
                    <TextField
                        label="Mobile"
                        value={data.mobile}
                        onChange={(e) => setData("mobile", e.target.value)}
                        error={Boolean(errors.mobile)}
                        helperText={errors.mobile}
                    />
                    <Autocomplete
                        multiple
                        options={roles}
                        getOptionLabel={(role) => role.name}
                        value={roles.filter((role) => data.roles.includes(role.id))}
                        onChange={(_, value) =>
                            setData(
                                "roles",
                                value.map((role) => role.id)
                            )
                        }
                        renderInput={(params) => (
                            <TextField
                                {...params}
                                label="Roles"
                                required
                                error={Boolean(errors.roles)}
                                helperText={errors.roles ?? "What this user may do in the panel."}
                            />
                        )}
                    />
                </Stack>
            </DialogContent>
            <DialogActions>
                <Button onClick={onClose}>Cancel</Button>
                <LoadingButton loading={processing} variant="contained" onClick={submit}>
                    Send invite
                </LoadingButton>
            </DialogActions>
        </Dialog>
    );
}

function Show({ referrer, users, roles, can, errors }) {
    const [inviting, setInviting] = useState(false);

    const resend = (user) =>
        router.post(
            route("admin.referrers.users.resend", [referrer.id, user.id]),
            {},
            { preserveScroll: true }
        );
    const toggleActive = (user) =>
        router.put(
            route("admin.referrers.users.active", [referrer.id, user.id]),
            { active: !user.active },
            { preserveScroll: true }
        );
    const makeOwner = (user) =>
        router.put(
            route("admin.referrers.owner", referrer.id),
            { user_id: user.id },
            { preserveScroll: true }
        );

    return (
        <Paper sx={{ p: 2 }}>
            <Stack direction="row" justifyContent="space-between" alignItems="center" mb={1}>
                <div>
                    <Typography variant="h6">{referrer.name}</Typography>
                    <Typography variant="body2" color="text.secondary">
                        LIS id {referrer.id} · {referrer.email ?? "no email"} ·{" "}
                        {referrer.phone ?? "no phone"}
                    </Typography>
                </div>
                {can.invite && (
                    <Button
                        variant="contained"
                        startIcon={<PersonAddIcon />}
                        onClick={() => setInviting(true)}
                    >
                        Invite user
                    </Button>
                )}
            </Stack>
            {!referrer.active && (
                <Alert severity="warning" sx={{ mb: 2 }}>
                    This center is switched off in the LIS. None of its users can sign in.
                </Alert>
            )}
            {errors?.user && (
                <Alert severity="error" sx={{ mb: 2 }}>
                    {errors.user}
                </Alert>
            )}
            <Typography variant="subtitle1" mt={2} mb={1}>
                Team
            </Typography>
            <Table size="small">
                <TableHead>
                    <TableRow>
                        <TableCell>Name</TableCell>
                        <TableCell>Email</TableCell>
                        <TableCell>Roles</TableCell>
                        <TableCell>Status</TableCell>
                        <TableCell align="right">Can sign in</TableCell>
                        <TableCell />
                    </TableRow>
                </TableHead>
                <TableBody>
                    {users.map((user) => (
                        <TableRow key={user.id}>
                            <TableCell>
                                {user.name}{" "}
                                {user.is_owner && (
                                    <Chip size="small" label="Owner" sx={{ ml: 1 }} />
                                )}
                            </TableCell>
                            <TableCell>{user.email}</TableCell>
                            <TableCell>{user.roles.join(", ")}</TableCell>
                            <TableCell>
                                {user.invite_pending ? (
                                    <Chip
                                        size="small"
                                        color="warning"
                                        label="Invite not accepted"
                                    />
                                ) : (
                                    <Chip size="small" color="success" label="Joined" />
                                )}
                            </TableCell>
                            <TableCell align="right">
                                <Tooltip title={user.is_owner ? "Choose another owner first" : ""}>
                                    <span>
                                        <Switch
                                            checked={user.active}
                                            disabled={!can.update || (user.is_owner && user.active)}
                                            onChange={() => toggleActive(user)}
                                        />
                                    </span>
                                </Tooltip>
                            </TableCell>
                            <TableCell align="right">
                                <Stack direction="row" spacing={1} justifyContent="flex-end">
                                    {can.update && user.invite_pending && (
                                        <Button size="small" onClick={() => resend(user)}>
                                            Resend invite
                                        </Button>
                                    )}
                                    {can.update && !user.is_owner && user.active && (
                                        <Button size="small" onClick={() => makeOwner(user)}>
                                            Make owner
                                        </Button>
                                    )}
                                </Stack>
                            </TableCell>
                        </TableRow>
                    ))}
                    {users.length === 0 && (
                        <TableRow>
                            <TableCell colSpan={6}>No users yet.</TableCell>
                        </TableRow>
                    )}
                </TableBody>
            </Table>
            <InviteDialog
                referrer={referrer}
                roles={roles}
                open={inviting}
                onClose={() => setInviting(false)}
            />
        </Paper>
    );
}

Show.layout = (page) => (
    <AuthenticatedLayout
        auth={page.props.auth}
        breadcrumbs={[
            { title: "Centers & Teams", link: route("admin.referrers.index"), icon: null },
            { title: page.props.referrer.name, link: null, icon: null },
        ]}
    >
        {page}
    </AuthenticatedLayout>
);

export default Show;
