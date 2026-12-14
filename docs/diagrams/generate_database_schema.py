#!/usr/bin/env python
"""Generate a professional database-schema diagram (high-resolution PNG) for the
AcadAlert *local MySQL* application tables used in the research paper.

This is documentation-only tooling. It does NOT touch any application/system
code, migrations, or configuration.

Scope (local MySQL only):
    users, risk_scores, risk_score_cache, risk_overrides,
    intervention_recommendations, student_recommendation_tracking, flags,
    escalations, cases, case_sessions, alert_acknowledgments,
    end_of_term_reports, audit_logs

Excluded: Laravel infrastructure tables (migrations, sessions, cache, jobs, ...)
and Mock API collections (grades, attendance, students, blocks, departments,
counselors, ...).

Usage:
    py docs/diagrams/generate_database_schema.py

Outputs (written next to this script):
    acadalerts_database_schema.png   -- high-resolution PNG (the deliverable)
    acadalerts_database_schema.mmd   -- editable Mermaid erDiagram source
"""

from __future__ import annotations

import os

import matplotlib

matplotlib.use("Agg")

import matplotlib.pyplot as plt
from matplotlib.font_manager import FontProperties
from matplotlib.patches import FancyArrowPatch, Rectangle
from matplotlib.textpath import TextPath, TextToPath

# --------------------------------------------------------------------------- #
# Style
# --------------------------------------------------------------------------- #
MONO = "DejaVu Sans Mono"
SANS = "DejaVu Sans"

NAME_FS = 7.6
TYPE_FS = 7.6
BADGE_FS = 6.6
HEADER_FS = 9.0

PAD_L = 10.0
PAD_R = 10.0
ROW_H = 19.0
HEADER_H = 27.0
CARD_BOTTOM = 6.0
GAP_COL = 14.0

GAP_X = 46.0
GAP_Y = 44.0
MARGIN = 44.0
COLS = 4

TITLE_H = 84.0
FOOTER_LH = 12.4

C_HEADER = "#1f2a44"
C_TEXT = "#1b2430"
C_TYPE = "#5a6b80"
C_REF = "#94a3b8"
C_GRID = "#d7dee8"
C_ROWB = "#f4f7fb"
C_BORDER = "#2c3e57"
C_CONN = "#8b9cb5"

BADGE_COLORS = {
    "PK": "#9a6b00",
    "FK": "#1f6feb",
    "UQ": "#1a7f37",
    "External FK": "#c2410c",
}

# --------------------------------------------------------------------------- #
# Schema definition
#   each column: (name, mysql_type, [badges], fk_target_or_None, is_external)
#   badges are drawn on the right; "External FK" marks Mock API references.
# --------------------------------------------------------------------------- #
SCHEMA = [
    {
        "name": "users",
        "cols": [
            ("id", "BIGINT UNSIGNED", ["PK"], None, False),
            ("name", "VARCHAR(255)", [], None, False),
            ("email", "VARCHAR(255)", ["UQ"], None, False),
            ("email_verified_at", "TIMESTAMP NULL", [], None, False),
            ("password", "VARCHAR(255)", [], None, False),
            ("role", "ENUM", [], None, False),
            ("is_active", "TINYINT(1)", [], None, False),
            ("remember_token", "VARCHAR(100) NULL", [], None, False),
            ("created_at", "TIMESTAMP NULL", [], None, False),
            ("updated_at", "TIMESTAMP NULL", [], None, False),
        ],
    },
    {
        "name": "risk_scores",
        "cols": [
            ("id", "BIGINT UNSIGNED", ["PK"], None, False),
            ("student_id", "BIGINT UNSIGNED", ["FK", "External FK"], "students.id", True),
            ("grading_period", "ENUM", [], None, False),
            ("school_year", "VARCHAR(9)", [], None, False),
            ("semester", "ENUM", [], None, False),
            ("risk_score", "INT", [], None, False),
            ("risk_level", "ENUM", [], None, False),
            ("ai_risk_level", "VARCHAR(10) NULL", [], None, False),
            ("financial_status", "VARCHAR(20) NULL", [], None, False),
            ("financial_balance", "DECIMAL(10,2) NULL", [], None, False),
            ("financial_snapshot", "JSON NULL", [], None, False),
            ("ai_explanation", "TEXT NULL", [], None, False),
            ("risk_factors", "JSON NULL", [], None, False),
            ("scoring_method", "ENUM", [], None, False),
            ("ai_response_raw", "TEXT NULL", [], None, False),
            ("api_attempt_count", "INT", [], None, False),
            ("last_api_error", "TEXT NULL", [], None, False),
            ("processing_status", "ENUM", [], None, False),
            ("created_at", "TIMESTAMP NULL", [], None, False),
            ("updated_at", "TIMESTAMP NULL", [], None, False),
        ],
    },
    {
        "name": "risk_score_cache",
        "cols": [
            ("id", "BIGINT UNSIGNED", ["PK"], None, False),
            ("block_id", "BIGINT UNSIGNED", ["FK", "External FK"], "blocks.id", True),
            ("grading_period", "VARCHAR(20)", [], None, False),
            ("school_year", "VARCHAR(9)", [], None, False),
            ("payload", "LONGTEXT", [], None, False),
            ("created_at", "TIMESTAMP NULL", [], None, False),
            ("updated_at", "TIMESTAMP NULL", [], None, False),
        ],
    },
    {
        "name": "risk_overrides",
        "cols": [
            ("id", "BIGINT UNSIGNED", ["PK"], None, False),
            ("student_id", "BIGINT UNSIGNED", ["FK", "External FK"], "students.id", True),
            ("original_risk_score_id", "BIGINT UNSIGNED NULL", ["FK"], "risk_scores.id", False),
            ("overridden_by", "BIGINT UNSIGNED", ["FK"], "users.id", False),
            ("school_year", "VARCHAR(9)", [], None, False),
            ("semester", "ENUM", [], None, False),
            ("grading_period", "ENUM", [], None, False),
            ("original_risk_score", "INT", [], None, False),
            ("original_risk_level", "ENUM", [], None, False),
            ("new_risk_level", "ENUM", [], None, False),
            ("reason", "TEXT", [], None, False),
            ("created_at", "TIMESTAMP NULL", [], None, False),
            ("updated_at", "TIMESTAMP NULL", [], None, False),
        ],
    },
    {
        "name": "intervention_recommendations",
        "cols": [
            ("id", "BIGINT UNSIGNED", ["PK"], None, False),
            ("student_id", "BIGINT UNSIGNED", ["FK", "External FK"], "students.id", True),
            ("grading_period", "VARCHAR(20)", [], None, False),
            ("school_year", "VARCHAR(20)", [], None, False),
            ("risk_factors", "JSON", [], None, False),
            ("suggested_actions", "JSON", [], None, False),
            ("generated_at", "TIMESTAMP", [], None, False),
            ("created_at", "TIMESTAMP NULL", [], None, False),
            ("updated_at", "TIMESTAMP NULL", [], None, False),
        ],
    },
    {
        "name": "student_recommendation_tracking",
        "cols": [
            ("id", "BIGINT UNSIGNED", ["PK"], None, False),
            ("student_id", "BIGINT UNSIGNED", ["FK", "External FK"], "students.id", True),
            ("recommendation_id", "BIGINT UNSIGNED", ["FK"], "intervention_recommendations.id", False),
            ("is_completed", "TINYINT(1)", [], None, False),
            ("completed_at", "TIMESTAMP NULL", [], None, False),
            ("created_at", "TIMESTAMP NULL", [], None, False),
            ("updated_at", "TIMESTAMP NULL", [], None, False),
        ],
    },
    {
        "name": "flags",
        "cols": [
            ("id", "BIGINT UNSIGNED", ["PK"], None, False),
            ("student_id", "BIGINT UNSIGNED", ["FK", "External FK"], "students.id", True),
            ("grading_period", "ENUM", [], None, False),
            ("school_year", "VARCHAR(9)", [], None, False),
            ("semester", "ENUM", [], None, False),
            ("flag_type", "ENUM", [], None, False),
            ("severity", "ENUM", [], None, False),
            ("message", "TEXT NULL", [], None, False),
            ("is_acknowledged", "TINYINT(1)", [], None, False),
            ("escalated_to_counselor_at", "TIMESTAMP NULL", [], None, False),
            ("consecutive_periods_count", "INT", [], None, False),
            ("created_at", "TIMESTAMP NULL", [], None, False),
            ("updated_at", "TIMESTAMP NULL", [], None, False),
        ],
    },
    {
        "name": "escalations",
        "cols": [
            ("id", "BIGINT UNSIGNED", ["PK"], None, False),
            ("student_id", "BIGINT UNSIGNED", ["FK", "External FK"], "students.id", True),
            ("escalated_by", "BIGINT UNSIGNED", ["FK"], "users.id", False),
            ("case_id", "BIGINT UNSIGNED NULL", ["FK"], "cases.id", False),
            ("intervention_recommendation_id", "BIGINT UNSIGNED NULL", ["FK"], "intervention_recommendations.id", False),
            ("school_year", "VARCHAR(9)", [], None, False),
            ("semester", "ENUM", [], None, False),
            ("grading_period", "ENUM", [], None, False),
            ("notes", "TEXT NULL", [], None, False),
            ("escalated_at", "TIMESTAMP", [], None, False),
            ("created_at", "TIMESTAMP NULL", [], None, False),
            ("updated_at", "TIMESTAMP NULL", [], None, False),
        ],
    },
    {
        "name": "cases",
        "cols": [
            ("id", "BIGINT UNSIGNED", ["PK"], None, False),
            ("student_id", "BIGINT UNSIGNED", ["FK", "External FK"], "students.id", True),
            ("counselor_id", "BIGINT UNSIGNED", ["FK", "External FK"], "counselors.id", True),
            ("escalated_by", "BIGINT UNSIGNED", ["FK"], "users.id", False),
            ("escalated_at", "TIMESTAMP", [], None, False),
            ("school_year", "VARCHAR(9)", [], None, False),
            ("semester", "ENUM", [], None, False),
            ("priority", "ENUM", [], None, False),
            ("status", "ENUM", [], None, False),
            ("risk_level_at_escalation", "ENUM", [], None, False),
            ("risk_score_at_escalation", "INT", [], None, False),
            ("intervention_recommendation", "TEXT NULL", [], None, False),
            ("intervention_included", "TINYINT(1)", [], None, False),
            ("intervention_edited", "TINYINT(1)", [], None, False),
            ("intervention_source_id", "BIGINT UNSIGNED NULL", ["FK"], "intervention_recommendations.id", False),
            ("resolved_at", "TIMESTAMP NULL", [], None, False),
            ("resolved_reason", "TEXT NULL", [], None, False),
            ("reopened_from_case_id", "BIGINT UNSIGNED NULL", ["FK"], "cases.id", False),
            ("created_at", "TIMESTAMP NULL", [], None, False),
            ("updated_at", "TIMESTAMP NULL", [], None, False),
        ],
    },
    {
        "name": "case_sessions",
        "cols": [
            ("id", "BIGINT UNSIGNED", ["PK"], None, False),
            ("case_id", "BIGINT UNSIGNED", ["FK"], "cases.id", False),
            ("session_date", "DATE", [], None, False),
            ("session_type", "ENUM", [], None, False),
            ("intervention_type", "VARCHAR(20) NULL", [], None, False),
            ("notes", "TEXT", [], None, False),
            ("action_taken", "TEXT NULL", [], None, False),
            ("follow_up_date", "DATE NULL", [], None, False),
            ("status_after_session", "ENUM NULL", [], None, False),
            ("created_at", "TIMESTAMP NULL", [], None, False),
            ("updated_at", "TIMESTAMP NULL", [], None, False),
        ],
    },
    {
        "name": "alert_acknowledgments",
        "cols": [
            ("id", "BIGINT UNSIGNED", ["PK"], None, False),
            ("student_id", "BIGINT UNSIGNED", ["FK", "External FK"], "students.id", True),
            ("flag_id", "BIGINT UNSIGNED", ["FK"], "flags.id", False),
            ("acknowledged_at", "TIMESTAMP", [], None, False),
            ("ip_address", "VARCHAR(45) NULL", [], None, False),
            ("created_at", "TIMESTAMP NULL", [], None, False),
            ("updated_at", "TIMESTAMP NULL", [], None, False),
        ],
    },
    {
        "name": "end_of_term_reports",
        "cols": [
            ("id", "BIGINT UNSIGNED", ["PK"], None, False),
            ("department_id", "BIGINT UNSIGNED", ["FK", "External FK"], "departments.id", True),
            ("school_year", "VARCHAR(9)", [], None, False),
            ("semester", "ENUM", [], None, False),
            ("grading_period", "ENUM", [], None, False),
            ("period_number", "TINYINT UNSIGNED", [], None, False),
            ("total_monitored", "INT UNSIGNED", [], None, False),
            ("low_count", "INT UNSIGNED", [], None, False),
            ("moderate_count", "INT UNSIGNED", [], None, False),
            ("high_count", "INT UNSIGNED", [], None, False),
            ("low_percentage", "DECIMAL(5,2)", [], None, False),
            ("moderate_percentage", "DECIMAL(5,2)", [], None, False),
            ("high_percentage", "DECIMAL(5,2)", [], None, False),
            ("previous_grading_period", "ENUM NULL", [], None, False),
            ("snapshot", "LONGTEXT", [], None, False),
            ("digest", "CHAR(64)", [], None, False),
            ("generated_by", "BIGINT UNSIGNED", ["FK"], "users.id", False),
            ("generated_at", "TIMESTAMP", [], None, False),
            ("is_shared", "TINYINT(1)", [], None, False),
            ("shared_roles", "JSON NULL", [], None, False),
            ("shared_at", "TIMESTAMP NULL", [], None, False),
            ("shared_by", "BIGINT UNSIGNED NULL", ["FK"], "users.id", False),
            ("created_at", "TIMESTAMP NULL", [], None, False),
            ("updated_at", "TIMESTAMP NULL", [], None, False),
        ],
    },
    {
        "name": "audit_logs",
        "cols": [
            ("id", "BIGINT UNSIGNED", ["PK"], None, False),
            ("user_id", "BIGINT UNSIGNED", ["FK"], "users.id", False),
            ("action", "VARCHAR(100)", [], None, False),
            ("model_type", "VARCHAR(100) NULL", [], None, False),
            ("model_id", "BIGINT UNSIGNED NULL", [], None, False),
            ("old_values", "JSON NULL", [], None, False),
            ("new_values", "JSON NULL", [], None, False),
            ("ip_address", "VARCHAR(45) NULL", [], None, False),
            ("created_at", "TIMESTAMP NULL", [], None, False),
            ("updated_at", "TIMESTAMP NULL", [], None, False),
        ],
    },
]

# Mock API collections referenced by [External FK] columns (out of scope).
EXTERNAL_COLLECTIONS = ["students", "blocks", "departments", "counselors"]

COMPOSITE_UNIQUES = [
    "risk_score_cache (block_id, grading_period, school_year)",
    "student_recommendation_tracking (student_id, recommendation_id)",
    "alert_acknowledgments (student_id, flag_id)",
    "end_of_term_reports (department_id, school_year, semester, grading_period)",
]

ENUM_DOMAINS = [
    "grading_period / previous_grading_period : Prelim, Midterm, Finals",
    "semester : 1st, 2nd",
    "users.role : admin, master_teacher, guidance_counselor, student",
    "risk_level (risk_scores / risk_overrides / cases) : Low, Moderate, High",
    "risk_scores.scoring_method : ai   |   risk_scores.processing_status : pending, processing, completed, failed",
    "flags.severity : low, medium, high, critical",
    "flags.flag_type : high_risk, consecutive_high_risk, low_attendance, failing_grade, "
    "attendance_warning, attendance_drop, counselor_update, counselor_action, status_update, "
    "priority_update, case_resolved, case_reopened, financial_risk",
    "cases.priority : Critical, High, Medium, Low",
    "cases.status / case_sessions.status_after_session : New, In Progress, Awaiting Parent, "
    "Awaiting Student, Referred, Resolved, Closed, Reopened",
    "case_sessions.session_type : In-person, Phone, Virtual, Parent Meeting",
]


# --------------------------------------------------------------------------- #
# Measurement helpers
# --------------------------------------------------------------------------- #
_TTP = TextToPath()


def text_width(text: str, size: float, family: str = MONO, weight: str = "normal") -> float:
    """Advance width of *text* in points (includes spaces and side bearings)."""
    if not text:
        return 0.0
    prop = FontProperties(family=family, size=size, weight=weight)
    return float(_TTP.get_text_width_height_descent(text, prop, False)[0])


def wrap_text(text: str, max_w: float, size: float, family: str = MONO) -> list:
    """Greedy word wrap so a line stays within *max_w* points."""
    words = text.split(" ")
    lines, cur = [], ""
    for word in words:
        trial = (cur + " " + word).strip()
        if not cur or text_width(trial, size, family) <= max_w:
            cur = trial
        else:
            lines.append(cur)
            cur = word
    if cur:
        lines.append(cur)
    return lines


def box_center(box: tuple) -> tuple:
    x0, y0, w, h = box
    return (x0 + w / 2.0, y0 + h / 2.0)


def edge_point(box: tuple, toward: tuple) -> tuple:
    """Point where the segment from *box* centre to *toward* crosses the box edge."""
    cx, cy = box_center(box)
    dx, dy = toward[0] - cx, toward[1] - cy
    if dx == 0 and dy == 0:
        return (cx, cy)
    x0, y0, w, h = box
    sx = (w / 2.0) / abs(dx) if dx else float("inf")
    sy = (h / 2.0) / abs(dy) if dy else float("inf")
    s = min(sx, sy)
    return (cx + dx * s, cy + dy * s)

# --------------------------------------------------------------------------- #
# Metrics
# --------------------------------------------------------------------------- #
BADGE_GAP = 5.0


def column_name_width() -> float:
    return max(text_width(c[0], NAME_FS, MONO) for t in SCHEMA for c in t["cols"])


def column_type_width() -> float:
    return max(text_width(c[1], TYPE_FS, MONO) for t in SCHEMA for c in t["cols"])


def right_block_width(table: dict) -> float:
    """Widest combination of ref-annotation + badges on the right of a row."""
    widest = 0.0
    for _, _, badges, ref, _ in table["cols"]:
        w = 0.0
        for b in badges:
            w += text_width("[" + b + "]", BADGE_FS, MONO, "bold") + BADGE_GAP
        if ref:
            w += text_width("\u2192 " + ref, BADGE_FS, MONO) + BADGE_GAP
        widest = max(widest, w)
    return widest


# --------------------------------------------------------------------------- #
# Drawing
# --------------------------------------------------------------------------- #
def draw_card(ax, box: tuple, table: dict, name_w: float, type_w: float) -> None:
    x0, y0, w, h = box
    ytop = y0 + h

    # body + alternating stripes
    ax.add_patch(Rectangle((x0, y0), w, h, facecolor="white",
                           edgecolor="none", zorder=3))
    for i in range(len(table["cols"])):
        if i % 2 == 1:
            rtop = ytop - HEADER_H - i * ROW_H
            ax.add_patch(Rectangle((x0, rtop - ROW_H), w, ROW_H,
                                   facecolor=C_ROWB, edgecolor="none", zorder=3.2))

    # header bar
    ax.add_patch(Rectangle((x0, ytop - HEADER_H), w, HEADER_H,
                           facecolor=C_HEADER, edgecolor="none", zorder=4))
    ax.text(x0 + PAD_L, ytop - HEADER_H / 2.0, table["name"],
            color="white", fontsize=HEADER_FS, fontweight="bold",
            family=SANS, va="center", ha="left", zorder=6)
    ax.text(x0 + w - PAD_R, ytop - HEADER_H / 2.0, "%d cols" % len(table["cols"]),
            color="#9fb2cf", fontsize=BADGE_FS, family=MONO,
            va="center", ha="right", zorder=6)

    # column rows
    type_x = x0 + PAD_L + name_w + GAP_COL
    for i, (name, mtype, badges, ref, _ext) in enumerate(table["cols"]):
        rtop = ytop - HEADER_H - i * ROW_H
        yc = rtop - ROW_H / 2.0

        ax.text(x0 + PAD_L, yc, name, color=C_TEXT, fontsize=NAME_FS,
                family=MONO, va="center", ha="left", zorder=6)
        ax.text(type_x, yc, mtype, color=C_TYPE, fontsize=TYPE_FS,
                family=MONO, va="center", ha="left", zorder=6)

        xr = x0 + w - PAD_R
        for b in reversed(badges):
            bt = "[" + b + "]"
            ax.text(xr, yc, bt, color=BADGE_COLORS[b], fontsize=BADGE_FS,
                    family=MONO, fontweight="bold", va="center", ha="right", zorder=6)
            xr -= text_width(bt, BADGE_FS, MONO, "bold") + BADGE_GAP
        if ref:
            rt = "\u2192 " + ref
            ax.text(xr, yc, rt, color=C_REF, fontsize=BADGE_FS,
                    family=MONO, va="center", ha="right", zorder=6)

    # row separators
    for i in range(1, len(table["cols"])):
        yl = ytop - HEADER_H - i * ROW_H
        ax.plot([x0, x0 + w], [yl, yl], color=C_GRID, lw=0.5, zorder=5)

    # outer border on top
    ax.add_patch(Rectangle((x0, y0), w, h, facecolor="none",
                           edgecolor=C_BORDER, lw=1.3, zorder=7))

def draw_connectors(ax, boxes: dict) -> None:
    """Draw curved FK connectors between local tables (drawn behind the cards)."""
    for table in SCHEMA:
        for _name, _type, badges, ref, ext in table["cols"]:
            if "FK" not in badges or ext or not ref:
                continue
            target = ref.split(".")[0]
            if target not in boxes or target == table["name"]:
                continue
            src_box = boxes[table["name"]]
            dst_box = boxes[target]
            p1 = edge_point(src_box, box_center(dst_box))
            p2 = edge_point(dst_box, box_center(src_box))
            ax.add_patch(FancyArrowPatch(
                p1, p2,
                connectionstyle="arc3,rad=0.14",
                arrowstyle="-|>", mutation_scale=9,
                color=C_CONN, lw=0.9, zorder=1, shrinkA=1.0, shrinkB=1.0,
            ))

FOOTER_FS = 7.2
FOOTER_INDENT = 14.0
LEGEND_GAP = 7.0


def build_footer_lines(footer_w: float) -> list:
    """Return a list of (kind, payload) footer rows; kind drives rendering."""
    lines = []

    legend = [
        ("Legend:", C_TEXT, "bold"),
        ("[PK]", BADGE_COLORS["PK"], "bold"), ("primary key", C_TEXT, "normal"),
        ("[FK]", BADGE_COLORS["FK"], "bold"), ("foreign key \u2192 local table", C_TEXT, "normal"),
        ("[UQ]", BADGE_COLORS["UQ"], "bold"), ("unique constraint", C_TEXT, "normal"),
        ("[External FK]", BADGE_COLORS["External FK"], "bold"),
        ("foreign key \u2192 Mock API collection", C_TEXT, "normal"),
    ]
    lines.append(("legend", legend))
    lines.append(("blank", None))

    lines.append(("header", "Composite unique keys"))
    for item in COMPOSITE_UNIQUES:
        lines.append(("bullet", item))
    lines.append(("blank", None))

    lines.append(("header", "ENUM domains"))
    for domain in ENUM_DOMAINS:
        wrapped = wrap_text(domain, footer_w - FOOTER_INDENT, FOOTER_FS, MONO)
        for j, seg in enumerate(wrapped):
            prefix = "\u2022 " if j == 0 else "  "
            lines.append(("text", FOOTER_INDENT, prefix + seg))
    lines.append(("blank", None))

    note = ("Out of scope (excluded from this diagram): Laravel infrastructure tables "
            "(migrations, sessions, cache, cache_locks, jobs, job_batches, failed_jobs, "
            "password_reset_tokens) and Mock API collections (grades, attendance, students, "
            "blocks, departments, counselors, programs, subjects, ...). [External FK] columns "
            "reference collections owned by the read-only Mock API core server.")
    for j, seg in enumerate(wrap_text(note, footer_w, FOOTER_FS, MONO)):
        lines.append(("text", 0.0, seg))
    return lines


def draw_footer(ax, x: float, y_top: float, footer_w: float) -> float:
    y = y_top
    for entry in build_footer_lines(footer_w):
        kind = entry[0]
        payload = entry[1] if len(entry) > 1 else None
        if kind == "blank":
            y -= FOOTER_LH * 0.55
            continue
        if kind == "header":
            ax.text(x, y, payload, color=C_HEADER, fontsize=FOOTER_FS + 0.6,
                    family=SANS, fontweight="bold", va="top", ha="left", zorder=6)
            y -= FOOTER_LH
            continue
        if kind == "legend":
            xx = x
            for seg, color, weight in payload:
                ax.text(xx, y, seg, color=color, fontsize=FOOTER_FS, family=MONO,
                        fontweight=weight, va="top", ha="left", zorder=6)
                xx += text_width(seg, FOOTER_FS, MONO, weight) + LEGEND_GAP
            y -= FOOTER_LH
            continue
        if kind == "bullet":
            ax.text(x, y, "\u2022 " + payload, color=C_TEXT, fontsize=FOOTER_FS,
                    family=MONO, va="top", ha="left", zorder=6)
            y -= FOOTER_LH
            continue
        # plain wrapped text: (indent, string)
        indent, text = entry[1], entry[2]
        ax.text(x + indent, y, text, color=C_TEXT, fontsize=FOOTER_FS,
                family=MONO, va="top", ha="left", zorder=6)
        y -= FOOTER_LH
    return y


def draw_title(ax, x: float, y_top: float) -> None:
    ax.text(x, y_top, "AcadAlert \u2014 Local MySQL Database Schema",
            color=C_HEADER, fontsize=17, family=SANS, fontweight="bold",
            va="top", ha="left", zorder=6)
    ax.text(x, y_top - 26, "Research prototype \u2022 13 application tables "
            "(Laravel infrastructure & Mock API collections excluded)",
            color=C_TYPE, fontsize=9, family=SANS, va="top", ha="left", zorder=6)
    ax.text(x, y_top - 42, "Columns show MySQL data types and constraints:  "
            "[PK] primary key  \u2022  [FK] local foreign key  \u2022  [UQ] unique  \u2022  "
            "[External FK] Mock API reference",
            color=C_TYPE, fontsize=8, family=SANS, va="top", ha="left", zorder=6)

def write_mermaid(path: str) -> None:
    import re

    def mm_type(mysql_type: str) -> str:
        m = re.match(r"[A-Za-z]+", mysql_type)
        return (m.group(0) if m else mysql_type).lower()

    def mm_key(badges) -> str:
        if "PK" in badges:
            return "PK"
        if "FK" in badges:
            return "FK"
        if "UQ" in badges:
            return "UK"
        return ""

    out = ["erDiagram"]
    for table in SCHEMA:
        out.append("    %s {" % table["name"])
        for name, mtype, badges, _ref, _ext in table["cols"]:
            key = mm_key(badges)
            line = "        %s %s" % (mm_type(mtype), name)
            if key:
                line += " " + key
            out.append(line)
        out.append("    }")
    # relationships (referenced-one ||--o{ referencing-many : fk_column)
    for table in SCHEMA:
        for name, _t, badges, ref, _ext in table["cols"]:
            if "FK" not in badges or not ref:
                continue
            target = ref.split(".")[0]
            out.append('    %s ||--o{ %s : "%s"' % (target, table["name"], name))
    with open(path, "w", encoding="utf-8") as fh:
        fh.write("\n".join(out) + "\n")


def main() -> None:
    here = os.path.dirname(os.path.abspath(__file__))
    out_png = os.path.join(here, "acadalerts_database_schema.png")
    out_mmd = os.path.join(here, "acadalerts_database_schema.mmd")

    name_w = column_name_width()
    type_w = column_type_width()
    right_w = max(right_block_width(t) for t in SCHEMA)

    card_w = PAD_L + name_w + GAP_COL + type_w + GAP_COL + right_w + PAD_R
    grid_w = 2.0 * MARGIN + COLS * card_w + (COLS - 1) * GAP_X
    footer_w = grid_w - 2.0 * MARGIN

    rows = [SCHEMA[i:i + COLS] for i in range(0, len(SCHEMA), COLS)]
    row_heights = [HEADER_H + max(len(t["cols"]) for t in row) * ROW_H + CARD_BOTTOM
                   for row in rows]
    grid_h = sum(row_heights) + (len(rows) - 1) * GAP_Y

    footer_lines = build_footer_lines(footer_w)
    footer_h = sum(FOOTER_LH * 0.55 if e[0] == "blank" else FOOTER_LH for e in footer_lines)
    footer_h += 8.0

    total_w = grid_w
    total_h = MARGIN + TITLE_H + grid_h + GAP_Y + footer_h + MARGIN

    fig = plt.figure(figsize=(total_w / 72.0, total_h / 72.0), dpi=200)
    fig.patch.set_facecolor("white")
    ax = fig.add_axes([0.0, 0.0, 1.0, 1.0])
    ax.set_xlim(0.0, total_w)
    ax.set_ylim(0.0, total_h)
    ax.axis("off")

    top_y = total_h - MARGIN
    grid_top = top_y - TITLE_H

    boxes = {}
    for r, row in enumerate(rows):
        row_top = grid_top - sum(row_heights[:r]) - r * GAP_Y
        for c, table in enumerate(row):
            x0 = MARGIN + c * (card_w + GAP_X)
            card_h = HEADER_H + len(table["cols"]) * ROW_H + CARD_BOTTOM
            boxes[table["name"]] = (x0, row_top - card_h, card_w, card_h)

    # draw order: connectors behind cards, title/footer on top
    draw_connectors(ax, boxes)
    for table in SCHEMA:
        draw_card(ax, boxes[table["name"]], table, name_w, type_w)

    draw_title(ax, MARGIN, top_y)

    grid_bottom = grid_top - grid_h
    draw_footer(ax, MARGIN, grid_bottom - GAP_Y, footer_w)

    fig.savefig(out_png, dpi=200, facecolor="white")
    write_mermaid(out_mmd)

    print("Wrote:", out_png)
    print("Wrote:", out_mmd)
    print("Canvas: %.0f x %.0f pt  -> ~%d x %d px @ 200 dpi"
          % (total_w, total_h, int(total_w / 72.0 * 200), int(total_h / 72.0 * 200)))


if __name__ == "__main__":
    main()
