import React from "react";
import { Head, useForm } from "@inertiajs/react";
import { Box, Grid, TextField, Typography } from "@mui/material";
import GuestLayout from "@/Layouts/GuestLayout";
import PasswordField from "@/Components/PasswordField";
import LoadingButton from "@/Components/LoadingButton.jsx";

export default function AcceptInvite({ email, name, action }) {
    const { data, setData, post, processing, errors } = useForm({
        password: "",
        password_confirmation: "",
    });

    const handleChange = (e) => setData(e.target.name, e.target.value);
    const handleSubmit = (e) => {
        e.preventDefault();
        post(action);
    };

    return (
        <GuestLayout>
            <Head title="Set your password" />
            <Box component="form" onSubmit={handleSubmit}>
                <Grid container spacing={2}>
                    <Grid size={12}>
                        <Typography variant="h6">Welcome, {name}</Typography>
                        <Typography variant="body2" color="text.secondary">
                            Choose a password for your account. You will then sign in with your
                            email, this password and a code we email you.
                        </Typography>
                    </Grid>
                    <Grid size={12} sx={{ width: "100%" }}>
                        <TextField disabled value={email} label="Email" fullWidth />
                    </Grid>
                    <Grid size={12} sx={{ width: "100%" }}>
                        <PasswordField
                            name="password"
                            value={data.password}
                            helperText={errors.password ?? ""}
                            error={Boolean(errors.password)}
                            label="Password"
                            autoComplete="new-password"
                            required
                            onChange={handleChange}
                            fullwidth
                        />
                    </Grid>
                    <Grid size={12} sx={{ width: "100%" }}>
                        <PasswordField
                            name="password_confirmation"
                            value={data.password_confirmation}
                            helperText={errors.password_confirmation ?? ""}
                            error={Boolean(errors.password_confirmation)}
                            label="Confirm password"
                            autoComplete="new-password"
                            required
                            onChange={handleChange}
                            fullwidth
                        />
                    </Grid>
                    <Grid size={12} display="flex" justifyContent="center">
                        <LoadingButton loading={processing} type="submit" variant="contained">
                            Set password
                        </LoadingButton>
                    </Grid>
                </Grid>
            </Box>
        </GuestLayout>
    );
}
