/** SPDX-License-Identifier: GPL-3.0-or-later */
package org.erthi.quraneducation;

import android.app.Activity;
import android.app.AlertDialog;
import android.content.ActivityNotFoundException;
import android.content.Intent;
import android.graphics.Color;
import android.graphics.Typeface;
import android.graphics.drawable.GradientDrawable;
import android.net.Uri;
import android.os.Build;
import android.os.Bundle;
import android.text.InputType;
import android.view.Gravity;
import android.view.View;
import android.view.WindowInsets;
import android.widget.Button;
import android.widget.EditText;
import android.widget.ImageView;
import android.widget.LinearLayout;
import android.widget.ScrollView;
import android.widget.TextView;
import android.widget.Toast;
import java.io.IOException;
import java.util.ArrayList;
import java.util.List;
import java.util.UUID;
import java.util.concurrent.Callable;
import java.util.concurrent.ExecutorService;
import java.util.concurrent.Executors;
import org.json.JSONArray;
import org.json.JSONException;
import org.json.JSONObject;

public final class MainActivity extends Activity {
    private static final int INK = Color.rgb(31, 48, 43);
    private static final int GREEN = Color.rgb(21, 98, 81);
    private static final int CREAM = Color.rgb(247, 243, 233);
    private static final int GOLD = Color.rgb(249, 212, 123);
    private static final int ERROR = Color.rgb(147, 44, 36);
    private static final String PREF_SERVER = "server";
    private static final String[] STATUSES = {"present", "absent", "excused"};
    private static final int[] STATUS_TEXT = {R.string.present, R.string.absent, R.string.excused};

    private final ExecutorService network = Executors.newSingleThreadExecutor();
    private final List<View> controls = new ArrayList<>();
    private ApiClient api;
    private String token;
    private PendingAttendance pending;
    private LinearLayout content;
    private TextView feedback;
    private Typeface typeface;
    private Runnable goBack;
    private boolean busy;

    @Override
    public void onCreate(Bundle state) {
        super.onCreate(state);
        boolean arabic = getResources().getConfiguration().getLocales().get(0).getLanguage().equals("ar");
        typeface = arabic ? Typeface.createFromAsset(getAssets(), "Amiri-Regular.ttf") : Typeface.DEFAULT;
        String server = getPreferences(MODE_PRIVATE).getString(PREF_SERVER, "");
        try {
            api = new ApiClient(server);
            showSignIn(0);
        } catch (IllegalArgumentException invalid) {
            showServer(server);
        }
    }

    @SuppressWarnings("deprecation")
    @Override
    public void onBackPressed() {
        if (busy) return;
        if (goBack == null) super.onBackPressed();
        else goBack.run();
    }

    @Override
    protected void onDestroy() {
        network.shutdownNow();
        super.onDestroy();
    }

    private void showServer(String value) {
        page(R.string.server, api == null ? null : () -> showSignIn(0));
        description(R.string.server_help);
        EditText server = input(R.string.server_hint, InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_VARIATION_URI);
        server.setText(value);
        button(R.string.continue_label, true, () -> {
            try {
                api = new ApiClient(server.getText().toString());
                getPreferences(MODE_PRIVATE).edit().putString(PREF_SERVER, api.server).apply();
                showSignIn(0);
            } catch (IllegalArgumentException invalid) {
                message(R.string.invalid_server, true);
            }
        });
        aboutLinks(() -> showServer(server.getText().toString()));
    }

    private void showSignIn(int notice) {
        page(R.string.sign_in, () -> showServer(api.server));
        TextView address = text(api.server, 14, GREEN);
        address.setTextDirection(View.TEXT_DIRECTION_LTR);
        address.setTextIsSelectable(true);
        content.addView(address);
        description(R.string.pair_help);
        button(R.string.open_pair, false, () -> openLink(api.pairingUrl()));
        EditText code = input(R.string.pair_code, InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_VARIATION_VISIBLE_PASSWORD);
        button(R.string.sign_in, true, () -> pair(code.getText().toString().trim()));
        button(R.string.change_server, false, () -> showServer(api.server));
        aboutLinks(() -> showSignIn(0));
        if (notice != 0) message(notice, true);
    }

    private void pair(String code) {
        if (!code.matches("[a-f0-9]{48}")) {
            message(R.string.bad_pair, true);
            return;
        }
        call(() -> api.request("session", "POST", null, json("code", code)), result -> {
            token = result.getString("accessToken");
            loadCircles();
        }, () -> pair(code), true);
    }

    private void loadCircles() {
        page(R.string.circles, null);
        call(() -> read("circles"), result -> {
            JSONArray circles = result.getJSONArray("circles");
            if (circles.length() == 0) description(R.string.no_circles);
            for (int index = 0; index < circles.length(); index++) {
                JSONObject circle = circles.getJSONObject(index);
                long id = circle.getLong("id");
                String name = circle.getString("name");
                button(name, true, () -> loadMeetings(id, name));
            }
            button(R.string.refresh, false, this::loadCircles);
            button(R.string.change_server, false, () -> {
                String previous = api.server;
                clearSession(true);
                showServer(previous);
            });
            button(R.string.sign_out, false, () -> {
                clearSession(true);
                showSignIn(0);
            });
            aboutLinks(this::loadCircles);
        }, this::loadCircles, false);
    }

    private void loadMeetings(long circleId, String circleName) {
        page(R.string.meetings, this::loadCircles);
        content.addView(text(circleName, 20, GREEN));
        call(() -> read("meetings&circleId=" + circleId), result -> {
            JSONArray meetings = result.getJSONArray("meetings");
            if (meetings.length() == 0) description(R.string.no_meetings);
            for (int index = 0; index < meetings.length(); index++) {
                JSONObject meeting = meetings.getJSONObject(index);
                long id = meeting.getLong("id");
                String topic = meeting.getString("topic");
                String title = meeting.getString("date") + (topic.isEmpty() ? "" : " · " + topic);
                button(title, true, () -> loadRoster(circleId, circleName, id, title));
            }
            button(R.string.refresh, false, () -> loadMeetings(circleId, circleName));
        }, () -> loadMeetings(circleId, circleName), false);
    }

    private void loadRoster(long circleId, String circleName, long meetingId, String title) {
        Runnable refresh = () -> loadRoster(circleId, circleName, meetingId, title);
        Runnable back = () -> loadMeetings(circleId, circleName);
        page(R.string.roster, back);
        content.addView(text(title, 18, GREEN));
        if (pending != null && pending.meetingId == meetingId) {
            showRetryWrite(refresh);
            return;
        }
        call(() -> read("roster&meetingId=" + meetingId), result -> {
            JSONArray students = result.getJSONArray("students");
            if (students.length() == 0) description(R.string.no_students);
            for (int index = 0; index < students.length(); index++) {
                JSONObject student = students.getJSONObject(index);
                String name = student.getString("name");
                long studentId = student.getLong("id");
                JSONObject attendance = student.optJSONObject("attendance");
                int current = attendance == null ? -1 : statusIndex(attendance.getString("status"));
                int statusLabel = current < 0 ? R.string.unrecorded : STATUS_TEXT[current];
                button(name + " · " + getString(statusLabel), false,
                        () -> chooseAttendance(meetingId, studentId, name, current, refresh));
            }
            button(R.string.refresh, false, refresh);
        }, refresh, false);
    }

    private void chooseAttendance(long meetingId, long studentId, String name, int current, Runnable refresh) {
        if (pending != null) {
            message(R.string.network_error, true);
            return;
        }
        String[] labels = {getString(R.string.present), getString(R.string.absent), getString(R.string.excused)};
        int[] selected = {current < 0 ? 0 : current};
        new AlertDialog.Builder(this)
                .setTitle(getString(R.string.choose_status, name))
                .setSingleChoiceItems(labels, selected[0], (dialog, position) -> selected[0] = position)
                .setPositiveButton(R.string.save, (dialog, which) -> {
                    pending = new PendingAttendance(meetingId, studentId, name, STATUSES[selected[0]]);
                    writeAttendance(refresh);
                })
                .setNegativeButton(android.R.string.cancel, null).show();
    }

    private void showRetryWrite(Runnable refresh) {
        content.addView(text(getString(R.string.pending_write, pending.name), 16, ERROR));
        button(R.string.retry_write, true, () -> writeAttendance(refresh));
    }

    private void writeAttendance(Runnable refresh) {
        PendingAttendance operation = pending;
        call(() -> api.request("attendance", "PUT", token, operation.body()), result -> {
            pending = null;
            Toast.makeText(this, R.string.saved, Toast.LENGTH_SHORT).show();
            refresh.run();
        }, () -> writeAttendance(refresh), false);
    }

    private JSONObject read(String resource) throws IOException, JSONException {
        return api.request(resource, "GET", token, null);
    }

    private void clearSession(boolean revoke) {
        String previousToken = token;
        ApiClient previousApi = api;
        token = null;
        pending = null;
        if (revoke && previousToken != null) {
            network.execute(() -> {
                try {
                    previousApi.request("session", "DELETE", previousToken, null);
                } catch (IOException | JSONException ignored) {
                    // A disconnected client still clears its local session immediately.
                }
            });
        }
    }

    private interface Result {
        void accept(JSONObject result) throws JSONException;
    }

    private void call(Callable<JSONObject> task, Result success, Runnable retry, boolean pairing) {
        if (busy) return;
        setBusy(true);
        message(R.string.loading, false);
        network.execute(() -> {
            JSONObject data = null;
            Exception failure = null;
            try {
                data = task.call();
            } catch (Exception error) {
                failure = error;
            }
            JSONObject response = data;
            Exception error = failure;
            runOnUiThread(() -> {
                if (isFinishing() || isDestroyed()) return;
                setBusy(false);
                if (error != null) {
                    showFailure(error, retry, pairing);
                    return;
                }
                feedback.setText("");
                try {
                    success.accept(response);
                } catch (JSONException malformed) {
                    message(R.string.server_error, true);
                }
            });
        });
    }

    private void showFailure(Exception error, Runnable retry, boolean pairing) {
        if (error instanceof ApiClient.HttpError) {
            int status = ((ApiClient.HttpError) error).status;
            if (status == 401) {
                clearSession(false);
                showSignIn(pairing ? R.string.invalid_pair : R.string.expired);
                return;
            }
            if (status == 403 || status == 404 || status == 409 || status == 422) {
                pending = null;
                message(R.string.unavailable, true);
                return;
            }
        }
        int label = error instanceof IOException && !(error instanceof ApiClient.HttpError)
                ? R.string.network_error : R.string.server_error;
        message(label, true);
        Button retryButton = button(pending == null ? R.string.retry : R.string.retry_write, true, () -> {});
        content.removeView(retryButton);
        content.addView(retryButton, content.indexOfChild(feedback) + 1);
        retryButton.setOnClickListener(view -> {
            content.removeView(retryButton);
            controls.remove(retryButton);
            retry.run();
        });
    }

    private void setBusy(boolean value) {
        busy = value;
        for (View control : controls) control.setEnabled(!busy);
    }

    private void aboutLinks(Runnable back) {
        button(R.string.about_system, false, () -> showAbout(false, back));
        button(R.string.about_developer, false, () -> showAbout(true, back));
    }

    private void showAbout(boolean developer, Runnable back) {
        page(developer ? R.string.about_developer : R.string.about_system, back);
        description(developer ? R.string.about_developer_body : R.string.about_system_body);
        if (developer) {
            button(R.string.erthi_site, true, () -> openLink("https://erthi.org/"));
            button(R.string.source_code, false, () -> openLink("https://github.com/Erthi-Org/Erthi-Quran-Education"));
        }
    }

    private void openLink(String url) {
        try {
            startActivity(new Intent(Intent.ACTION_VIEW, Uri.parse(url)));
        } catch (ActivityNotFoundException unavailable) {
            message(R.string.no_browser, true);
        }
    }

    private void page(int title, Runnable back) {
        goBack = back;
        controls.clear();
        ScrollView scroll = new ScrollView(this);
        scroll.setFillViewport(true);
        scroll.setBackgroundColor(CREAM);
        if (Build.VERSION.SDK_INT >= 30) {
            scroll.setOnApplyWindowInsetsListener((view, insets) -> {
                android.graphics.Insets bounds = insets.getInsets(WindowInsets.Type.systemBars()
                        | WindowInsets.Type.displayCutout() | WindowInsets.Type.ime());
                view.setPadding(bounds.left, bounds.top, bounds.right, bounds.bottom);
                return insets;
            });
        }
        content = new LinearLayout(this);
        content.setOrientation(LinearLayout.VERTICAL);
        content.setPadding(dp(20), dp(16), dp(20), dp(24));
        scroll.addView(content);
        setContentView(scroll);
        if (back != null) {
            Button backButton = button(R.string.back, false, back);
            backButton.setCompoundDrawablesRelativeWithIntrinsicBounds(R.drawable.back_arrow, 0, 0, 0);
        }

        LinearLayout header = new LinearLayout(this);
        header.setGravity(Gravity.CENTER_VERTICAL);
        header.setPadding(dp(14), dp(12), dp(14), dp(12));
        header.setBackground(shape(GREEN, GREEN));
        ImageView logo = new ImageView(this);
        logo.setImageResource(R.drawable.logo);
        LinearLayout.LayoutParams logoSize = new LinearLayout.LayoutParams(dp(44), dp(44));
        logoSize.setMarginEnd(dp(10));
        header.addView(logo, logoSize);
        header.addView(text(getString(R.string.app_name), 22, GOLD));
        content.addView(header);
        TextView heading = text(getString(title), 27, INK);
        heading.setPadding(0, dp(14), 0, dp(6));
        if (Build.VERSION.SDK_INT >= 28) {
            heading.setAccessibilityHeading(true);
        }
        content.addView(heading);
        feedback = text("", 16, INK);
        feedback.setAccessibilityLiveRegion(View.ACCESSIBILITY_LIVE_REGION_POLITE);
        content.addView(feedback);
    }

    private void message(int resource, boolean error) {
        feedback.setTextColor(error ? ERROR : GREEN);
        feedback.setText(resource);
    }

    private TextView text(String value, int size, int color) {
        TextView view = new TextView(this);
        view.setText(value);
        view.setTextSize(size);
        view.setTextColor(color);
        view.setTypeface(typeface);
        return view;
    }

    private void description(int resource) {
        TextView body = text(getString(resource), 17, INK);
        body.setPadding(0, dp(4), 0, dp(8));
        content.addView(body);
    }

    private EditText input(int hint, int type) {
        EditText field = new EditText(this);
        field.setSingleLine();
        field.setInputType(type);
        field.setHint(hint);
        field.setTextDirection(View.TEXT_DIRECTION_LTR);
        field.setGravity(Gravity.START | Gravity.CENTER_VERTICAL);
        field.setImportantForAutofill(View.IMPORTANT_FOR_AUTOFILL_NO);
        field.setSelectAllOnFocus(false);
        field.setPadding(dp(12), dp(6), dp(12), dp(6));
        field.setBackground(shape(Color.WHITE, GREEN));
        field.setMinHeight(dp(48));
        content.addView(field);
        controls.add(field);
        return field;
    }

    private Button button(int title, boolean primary, Runnable action) {
        return button(getString(title), primary, action);
    }

    private Button button(String title, boolean primary, Runnable action) {
        Button button = new Button(this);
        button.setText(title);
        button.setAllCaps(false);
        button.setTypeface(typeface);
        button.setTextSize(17);
        button.setTextColor(primary ? Color.WHITE : GREEN);
        button.setBackground(shape(primary ? GREEN : Color.WHITE, GREEN));
        button.setPadding(dp(12), dp(7), dp(12), dp(7));
        button.setMinHeight(dp(48));
        LinearLayout.LayoutParams size = new LinearLayout.LayoutParams(-1, -2);
        size.topMargin = dp(8);
        content.addView(button, size);
        button.setOnClickListener(view -> action.run());
        controls.add(button);
        return button;
    }

    private GradientDrawable shape(int fill, int outline) {
        GradientDrawable shape = new GradientDrawable();
        shape.setColor(fill);
        shape.setStroke(dp(1), outline);
        shape.setCornerRadius(dp(12));
        return shape;
    }

    private int dp(int value) {
        return Math.round(value * getResources().getDisplayMetrics().density);
    }

    private static int statusIndex(String status) {
        for (int index = 0; index < STATUSES.length; index++) {
            if (STATUSES[index].equals(status)) return index;
        }
        return -1;
    }

    private static JSONObject json(String key, String value) throws JSONException {
        return new JSONObject().put(key, value);
    }

    private static final class PendingAttendance {
        final long meetingId;
        final long studentId;
        final String name;
        final String status;
        final String requestId = UUID.randomUUID().toString().replace("-", "");

        PendingAttendance(long meetingId, long studentId, String name, String status) {
            this.meetingId = meetingId;
            this.studentId = studentId;
            this.name = name;
            this.status = status;
        }

        JSONObject body() throws JSONException {
            return new JSONObject().put("meetingId", meetingId).put("studentId", studentId)
                    .put("status", status).put("requestId", requestId);
        }
    }
}
