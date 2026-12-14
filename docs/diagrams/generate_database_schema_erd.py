#!/usr/bin/env python
"""Generate an academic-style ERD (crow's-foot notation) of the AcadAlert *local
MySQL* tables for the research paper.

Documentation-only tooling. It does NOT touch any application/system code.

Style mirrors a standard academic database diagram:
  * rounded-rectangle table boxes with a solid blue header (white table name)
  * one row per column: [Column Name] .......... [Data Type]  [pk|fk]
  * crow's-foot connection lines (double-bar "one" end, crow's-foot "many" end)
    joining a parent PK to a child FK
  * clean white background

Scope (local MySQL only):
    users, risk_scores, risk_score_cache, risk_overrides,
    intervention_recommendations, student_recommendation_tracking, flags,
    escalations, cases, case_sessions, alert_acknowledgments,
    end_of_term_reports, audit_logs
(Laravel infrastructure tables and Mock API collections are excluded; Mock API
referencing columns are simply shown with their migration data type.)

Usage:
    py docs/diagrams/generate_database_schema_erd.py

Outputs (written next to this script):
    acadalerts_database_schema.png   -- high-resolution PNG (the deliverable)
    acadalerts_database_schema.dot   -- Graphviz source (HTML-like labels)
    acadalerts_database_schema.mmd   -- Mermaid erDiagram source
"""

from __future__ import annotations

import os

import matplotlib

matplotlib.use("Agg")

import matplotlib.pyplot as plt
import numpy as np
from matplotlib.font_manager import FontProperties
from matplotlib.patches import FancyBboxPatch, PathPatch, Rectangle
from matplotlib.path import Path as MPath
from matplotlib.textpath import TextToPath

# --------------------------------------------------------------------------- #
# Style
# --------------------------------------------------------------------------- #
MONO = "DejaVu Sans Mono"
SANS = "DejaVu Sans"

NAME_FS = 10.5
TYPE_FS = 9.6
TAG_FS = 8.6
HEADER_FS = 11.5
TITLE_FS = 18.0

PAD_X = 13.0
HEADER_H = 34.0
ROW_H = 27.0
CARD_RADIUS = 8.0
CARD_BOTTOM = 5.0
GAP_MID = 26.0      # min gap between column name and the right-hand type/tag
GAP_TAG = 7.0       # gap between type and the pk/fk tag

GAP_X = 60.0
GAP_Y = 58.0
MARGIN = 46.0
COLS = 4
TITLE_H = 70.0

LINE_COLOR = "#2b3440"
LINE_W = 1.5
CARD_BORDER = "#2f6fd0"        # solid blue border (matches header)
HEADER_FILL = "#2f6fd0"        # solid blue header
HEADER_TEXT = "#ffffff"        # white table name
ROW_LINE = "#e3e8ef"
NAME_COLOR = "#1d2430"
TYPE_COLOR = "#9aa7b8"
TAG_COLOR = "#d9772e"
TITLE_COLOR = "#111827"
SUBTITLE_COLOR = "#6b7280"

# --------------------------------------------------------------------------- #
# Schema:  (table_name, [ (column, data_type, tag) ... ])
#   tag in {"pk", "fk", "uq", ""}
# --------------------------------------------------------------------------- #
TABLES = [
    ("users", [
        ("id", "BIGINT UNSIGNED", "pk"),
        ("name", "VARCHAR(255)", ""),
        ("email", "VARCHAR(255)", "uq"),
        ("email_verified_at", "TIMESTAMP", ""),
        ("password", "VARCHAR(255)", ""),
        ("role", "ENUM", ""),
        ("is_active", "TINYINT(1)", ""),
        ("remember_token", "VARCHAR(100)", ""),
        ("created_at", "TIMESTAMP", ""),
        ("updated_at", "TIMESTAMP", ""),
    ]),
    ("risk_scores", [
        ("id", "BIGINT UNSIGNED", "pk"),
        ("student_id", "BIGINT UNSIGNED", "fk"),
        ("grading_period", "ENUM", ""),
        ("school_year", "VARCHAR(9)", ""),
        ("semester", "ENUM", ""),
        ("risk_score", "INT", ""),
        ("risk_level", "ENUM", ""),
        ("ai_risk_level", "VARCHAR(10)", ""),
        ("financial_status", "VARCHAR(20)", ""),
        ("financial_balance", "DECIMAL(10,2)", ""),
        ("financial_snapshot", "JSON", ""),
        ("ai_explanation", "TEXT", ""),
        ("risk_factors", "JSON", ""),
        ("scoring_method", "ENUM", ""),
        ("ai_response_raw", "TEXT", ""),
        ("api_attempt_count", "INT", ""),
        ("last_api_error", "TEXT", ""),
        ("processing_status", "ENUM", ""),
        ("created_at", "TIMESTAMP", ""),
        ("updated_at", "TIMESTAMP", ""),
    ]),
    ("risk_score_cache", [
        ("id", "BIGINT UNSIGNED", "pk"),
        ("block_id", "BIGINT UNSIGNED", "fk"),
        ("grading_period", "VARCHAR(20)", ""),
        ("school_year", "VARCHAR(9)", ""),
        ("payload", "LONGTEXT", ""),
        ("created_at", "TIMESTAMP", ""),
        ("updated_at", "TIMESTAMP", ""),
    ]),
    ("risk_overrides", [
        ("id", "BIGINT UNSIGNED", "pk"),
        ("student_id", "BIGINT UNSIGNED", "fk"),
        ("original_risk_score_id", "BIGINT UNSIGNED", "fk"),
        ("overridden_by", "BIGINT UNSIGNED", "fk"),
        ("school_year", "VARCHAR(9)", ""),
        ("semester", "ENUM", ""),
        ("grading_period", "ENUM", ""),
        ("original_risk_score", "INT", ""),
        ("original_risk_level", "ENUM", ""),
        ("new_risk_level", "ENUM", ""),
        ("reason", "TEXT", ""),
        ("created_at", "TIMESTAMP", ""),
        ("updated_at", "TIMESTAMP", ""),
    ]),
    ("intervention_recommendations", [
        ("id", "BIGINT UNSIGNED", "pk"),
        ("student_id", "BIGINT UNSIGNED", "fk"),
        ("grading_period", "VARCHAR(20)", ""),
        ("school_year", "VARCHAR(20)", ""),
        ("risk_factors", "JSON", ""),
        ("suggested_actions", "JSON", ""),
        ("generated_at", "TIMESTAMP", ""),
        ("created_at", "TIMESTAMP", ""),
        ("updated_at", "TIMESTAMP", ""),
    ]),
    ("student_recommendation_tracking", [
        ("id", "BIGINT UNSIGNED", "pk"),
        ("student_id", "BIGINT UNSIGNED", "fk"),
        ("recommendation_id", "BIGINT UNSIGNED", "fk"),
        ("is_completed", "TINYINT(1)", ""),
        ("completed_at", "TIMESTAMP", ""),
        ("created_at", "TIMESTAMP", ""),
        ("updated_at", "TIMESTAMP", ""),
    ]),
    ("flags", [
        ("id", "BIGINT UNSIGNED", "pk"),
        ("student_id", "BIGINT UNSIGNED", "fk"),
        ("grading_period", "ENUM", ""),
        ("school_year", "VARCHAR(9)", ""),
        ("semester", "ENUM", ""),
        ("flag_type", "ENUM", ""),
        ("severity", "ENUM", ""),
        ("message", "TEXT", ""),
        ("is_acknowledged", "TINYINT(1)", ""),
        ("escalated_to_counselor_at", "TIMESTAMP", ""),
        ("consecutive_periods_count", "INT", ""),
        ("created_at", "TIMESTAMP", ""),
        ("updated_at", "TIMESTAMP", ""),
    ]),
    ("escalations", [
        ("id", "BIGINT UNSIGNED", "pk"),
        ("student_id", "BIGINT UNSIGNED", "fk"),
        ("escalated_by", "BIGINT UNSIGNED", "fk"),
        ("case_id", "BIGINT UNSIGNED", "fk"),
        ("intervention_recommendation_id", "BIGINT UNSIGNED", "fk"),
        ("school_year", "VARCHAR(9)", ""),
        ("semester", "ENUM", ""),
        ("grading_period", "ENUM", ""),
        ("notes", "TEXT", ""),
        ("escalated_at", "TIMESTAMP", ""),
        ("created_at", "TIMESTAMP", ""),
        ("updated_at", "TIMESTAMP", ""),
    ]),
    ("cases", [
        ("id", "BIGINT UNSIGNED", "pk"),
        ("student_id", "BIGINT UNSIGNED", "fk"),
        ("counselor_id", "BIGINT UNSIGNED", "fk"),
        ("escalated_by", "BIGINT UNSIGNED", "fk"),
        ("escalated_at", "TIMESTAMP", ""),
        ("school_year", "VARCHAR(9)", ""),
        ("semester", "ENUM", ""),
        ("priority", "ENUM", ""),
        ("status", "ENUM", ""),
        ("risk_level_at_escalation", "ENUM", ""),
        ("risk_score_at_escalation", "INT", ""),
        ("intervention_recommendation", "TEXT", ""),
        ("intervention_included", "TINYINT(1)", ""),
        ("intervention_edited", "TINYINT(1)", ""),
        ("intervention_source_id", "BIGINT UNSIGNED", "fk"),
        ("resolved_at", "TIMESTAMP", ""),
        ("resolved_reason", "TEXT", ""),
        ("reopened_from_case_id", "BIGINT UNSIGNED", "fk"),
        ("created_at", "TIMESTAMP", ""),
        ("updated_at", "TIMESTAMP", ""),
    ]),
    ("case_sessions", [
        ("id", "BIGINT UNSIGNED", "pk"),
        ("case_id", "BIGINT UNSIGNED", "fk"),
        ("session_date", "DATE", ""),
        ("session_type", "ENUM", ""),
        ("intervention_type", "VARCHAR(20)", ""),
        ("notes", "TEXT", ""),
        ("action_taken", "TEXT", ""),
        ("follow_up_date", "DATE", ""),
        ("status_after_session", "ENUM", ""),
        ("created_at", "TIMESTAMP", ""),
        ("updated_at", "TIMESTAMP", ""),
    ]),
    ("alert_acknowledgments", [
        ("id", "BIGINT UNSIGNED", "pk"),
        ("student_id", "BIGINT UNSIGNED", "fk"),
        ("flag_id", "BIGINT UNSIGNED", "fk"),
        ("acknowledged_at", "TIMESTAMP", ""),
        ("ip_address", "VARCHAR(45)", ""),
        ("created_at", "TIMESTAMP", ""),
        ("updated_at", "TIMESTAMP", ""),
    ]),
    ("end_of_term_reports", [
        ("id", "BIGINT UNSIGNED", "pk"),
        ("department_id", "BIGINT UNSIGNED", "fk"),
        ("school_year", "VARCHAR(9)", ""),
        ("semester", "ENUM", ""),
        ("grading_period", "ENUM", ""),
        ("period_number", "TINYINT UNSIGNED", ""),
        ("total_monitored", "INT UNSIGNED", ""),
        ("low_count", "INT UNSIGNED", ""),
        ("moderate_count", "INT UNSIGNED", ""),
        ("high_count", "INT UNSIGNED", ""),
        ("low_percentage", "DECIMAL(5,2)", ""),
        ("moderate_percentage", "DECIMAL(5,2)", ""),
        ("high_percentage", "DECIMAL(5,2)", ""),
        ("previous_grading_period", "ENUM", ""),
        ("snapshot", "LONGTEXT", ""),
        ("digest", "CHAR(64)", ""),
        ("generated_by", "BIGINT UNSIGNED", "fk"),
        ("generated_at", "TIMESTAMP", ""),
        ("is_shared", "TINYINT(1)", ""),
        ("shared_roles", "JSON", ""),
        ("shared_at", "TIMESTAMP", ""),
        ("shared_by", "BIGINT UNSIGNED", "fk"),
        ("created_at", "TIMESTAMP", ""),
        ("updated_at", "TIMESTAMP", ""),
    ]),
    ("audit_logs", [
        ("id", "BIGINT UNSIGNED", "pk"),
        ("user_id", "BIGINT UNSIGNED", "fk"),
        ("action", "VARCHAR(100)", ""),
        ("model_type", "VARCHAR(100)", ""),
        ("model_id", "BIGINT UNSIGNED", ""),
        ("old_values", "JSON", ""),
        ("new_values", "JSON", ""),
        ("ip_address", "VARCHAR(45)", ""),
        ("created_at", "TIMESTAMP", ""),
        ("updated_at", "TIMESTAMP", ""),
    ]),
]

# Local (non-mock) relationships: (parent, parent_pk_column, child, child_fk_column)
RELATIONSHIPS = [
    ("users", "id", "risk_overrides", "overridden_by"),
    ("users", "id", "escalations", "escalated_by"),
    ("users", "id", "cases", "escalated_by"),
    ("users", "id", "end_of_term_reports", "generated_by"),
    ("users", "id", "end_of_term_reports", "shared_by"),
    ("users", "id", "audit_logs", "user_id"),
    ("risk_scores", "id", "risk_overrides", "original_risk_score_id"),
    ("intervention_recommendations", "id", "student_recommendation_tracking", "recommendation_id"),
    ("intervention_recommendations", "id", "escalations", "intervention_recommendation_id"),
    ("intervention_recommendations", "id", "cases", "intervention_source_id"),
    ("cases", "id", "escalations", "case_id"),
    ("cases", "id", "case_sessions", "case_id"),
    ("cases", "id", "cases", "reopened_from_case_id"),
    ("flags", "id", "alert_acknowledgments", "flag_id"),
]

# --------------------------------------------------------------------------- #
# Helpers
# --------------------------------------------------------------------------- #
_TTP = TextToPath()


def text_width(text: str, size: float, family: str = MONO, weight: str = "normal") -> float:
    if not text:
        return 0.0
    prop = FontProperties(family=family, size=size, weight=weight)
    return float(_TTP.get_text_width_height_descent(text, prop, False)[0])


def rounded_path(points: list, r: float) -> MPath:
    """Orthogonal polyline with rounded corners -> matplotlib Path."""
    pts = [np.asarray(p, dtype=float) for p in points]
    verts = [tuple(pts[0])]
    codes = [MPath.MOVETO]
    for i in range(1, len(pts) - 1):
        p0, p1, p2 = pts[i - 1], pts[i], pts[i + 1]
        v1, v2 = p0 - p1, p2 - p1
        l1, l2 = float(np.linalg.norm(v1)), float(np.linalg.norm(v2))
        if l1 < 1e-6 or l2 < 1e-6:
            verts.append(tuple(p1))
            codes.append(MPath.LINETO)
            continue
        rr = min(r, l1 / 2.0, l2 / 2.0)
        a = p1 + v1 / l1 * rr
        b = p1 + v2 / l2 * rr
        verts.append(tuple(a))
        codes.append(MPath.LINETO)
        verts.append(tuple(p1))
        codes.append(MPath.CURVE3)
        verts.append(tuple(b))
        codes.append(MPath.CURVE3)
    verts.append(tuple(pts[-1]))
    codes.append(MPath.LINETO)
    return MPath(verts, codes)


def draw_one_marker(ax, edge_pt, out_dir, color=LINE_COLOR, lw=LINE_W):
    """Crow's-foot 'one and only one' end: two perpendicular ticks."""
    ox, oy = out_dir
    px, py = -oy, ox
    for dist in (4.0, 10.5):
        cx, cy = edge_pt[0] + ox * dist, edge_pt[1] + oy * dist
        ax.plot([cx - px * 5.2, cx + px * 5.2],
                [cy - py * 5.2, cy + py * 5.2],
                color=color, lw=lw, zorder=2, solid_capstyle="round")


def draw_many_marker(ax, edge_pt, out_dir, color=LINE_COLOR, lw=LINE_W):
    """Crow's-foot 'many' end: three prongs fanning onto the table edge."""
    ox, oy = out_dir
    px, py = -oy, ox
    apex = (edge_pt[0] + ox * 11.0, edge_pt[1] + oy * 11.0)
    targets = [
        edge_pt,
        (edge_pt[0] + px * 7.0, edge_pt[1] + py * 7.0),
        (edge_pt[0] - px * 7.0, edge_pt[1] - py * 7.0),
    ]
    for t in targets:
        ax.plot([apex[0], t[0]], [apex[1], t[1]], color=color, lw=lw,
                zorder=2, solid_capstyle="round")

ROUND = "round,pad=0,rounding_size=%.1f" % CARD_RADIUS


def draw_icon(ax, cx: float, cy: float, s: float, color: str) -> None:
    """Small table/data grid icon shown in the header's top-right corner."""
    ax.add_patch(FancyBboxPatch((cx - s, cy - s), 2 * s, 2 * s,
                                boxstyle="round,pad=0,rounding_size=2.0",
                                facecolor="none", edgecolor=color, lw=1.1, zorder=6))
    ax.plot([cx - s, cx + s], [cy + s * 0.35, cy + s * 0.35],
            color=color, lw=1.0, zorder=6)
    ax.plot([cx, cx], [cy - s, cy + s * 0.35], color=color, lw=1.0, zorder=6)


def draw_card(ax, box, name, cols, name_w, type_w, tag_w) -> None:
    x0, y0, w, h = box
    ytop = y0 + h

    # body
    ax.add_patch(FancyBboxPatch((x0, y0), w, h, boxstyle=ROUND,
                                facecolor="white", edgecolor="none", zorder=3))
    # header (rounded at the top, squared at the bottom)
    ax.add_patch(FancyBboxPatch((x0, ytop - HEADER_H), w, HEADER_H, boxstyle=ROUND,
                                facecolor=HEADER_FILL, edgecolor="none", zorder=4))
    ax.add_patch(Rectangle((x0, ytop - HEADER_H), w, CARD_RADIUS,
                           facecolor=HEADER_FILL, edgecolor="none", zorder=4))
    ax.text(x0 + PAD_X, ytop - HEADER_H / 2.0, name, color=HEADER_TEXT,
            fontsize=HEADER_FS, fontweight="bold", family=SANS,
            va="center", ha="left", zorder=6)
    draw_icon(ax, x0 + w - PAD_X - 7.0, ytop - HEADER_H / 2.0, 7.0, HEADER_TEXT)

    # column rows
    type_right = x0 + w - PAD_X - tag_w - GAP_TAG
    for i, (cname, ctype, tag) in enumerate(cols):
        rtop = ytop - HEADER_H - i * ROW_H
        yc = rtop - ROW_H / 2.0
        ax.text(x0 + PAD_X, yc, cname, color=NAME_COLOR, fontsize=NAME_FS,
                family=SANS, va="center", ha="left", zorder=6)
        ax.text(type_right, yc, ctype, color=TYPE_COLOR, fontsize=TYPE_FS,
                family=MONO, va="center", ha="right", zorder=6)
        if tag:
            ax.text(x0 + w - PAD_X, yc, tag, color=TAG_COLOR, fontsize=TAG_FS,
                    family=SANS, fontweight="bold", va="center", ha="right", zorder=6)

    # row separators
    for i in range(1, len(cols)):
        yl = ytop - HEADER_H - i * ROW_H
        ax.plot([x0, x0 + w], [yl, yl], color=ROW_LINE, lw=0.8, zorder=5)

    # card outline on top
    ax.add_patch(FancyBboxPatch((x0, y0), w, h, boxstyle=ROUND,
                                facecolor="none", edgecolor=CARD_BORDER, lw=1.6, zorder=7))

# --------------------------------------------------------------------------- #
# Relationships
# --------------------------------------------------------------------------- #
def _center(box):
    x0, y0, w, h = box
    return (x0 + w / 2.0, y0 + h / 2.0)


def _column_y(box, cols, colname):
    x0, y0, w, h = box
    for i, (cn, _ct, _tg) in enumerate(cols):
        if cn == colname:
            return y0 + h - HEADER_H - i * ROW_H - ROW_H / 2.0
    return y0 + h / 2.0


def route(parent_box, pcols, ppk, child_box, ccols, cfk):
    """Return (points, out_parent_dir, out_child_dir) for an orthogonal route."""
    pcx, pcy = _center(parent_box)
    ccx, ccy = _center(child_box)
    py = _column_y(parent_box, pcols, ppk)
    cy = _column_y(child_box, ccols, cfk)
    dx, dy = ccx - pcx, ccy - pcy

    if abs(dx) >= abs(dy):
        if dx >= 0:
            p = (parent_box[0] + parent_box[2], py)
            q = (child_box[0], cy)
            out_p, out_c = (1.0, 0.0), (-1.0, 0.0)
        else:
            p = (parent_box[0], py)
            q = (child_box[0] + child_box[2], cy)
            out_p, out_c = (-1.0, 0.0), (1.0, 0.0)
        if abs(p[1] - q[1]) < 1.0:
            pts = [p, q]
        else:
            midx = (p[0] + q[0]) / 2.0
            pts = [p, (midx, p[1]), (midx, q[1]), q]
    else:
        if dy >= 0:  # child above
            p = (pcx, parent_box[1] + parent_box[3])
            q = (ccx, child_box[1])
            out_p, out_c = (0.0, 1.0), (0.0, -1.0)
        else:        # child below
            p = (pcx, parent_box[1])
            q = (ccx, child_box[1] + child_box[3])
            out_p, out_c = (0.0, -1.0), (0.0, 1.0)
        if abs(p[0] - q[0]) < 1.0:
            pts = [p, q]
        else:
            midy = (p[1] + q[1]) / 2.0
            pts = [p, (p[0], midy), (q[0], midy), q]
    return pts, out_p, out_c


CHANNEL_STUB = 11.0
CHANNEL_STEP = 7.0


def path_hits_cards(pts, boxes, exclude=()):
    """True if the polyline passes through the interior of any table card."""
    for i in range(len(pts) - 1):
        a = np.asarray(pts[i], dtype=float)
        b = np.asarray(pts[i + 1], dtype=float)
        steps = max(2, int(np.linalg.norm(b - a) // 4.0) + 1)
        for t in np.linspace(0.0, 1.0, steps):
            x, y = a + (b - a) * t
            for nm, (x0, y0, w, h) in boxes.items():
                if nm in exclude:
                    continue
                if x0 + 2.0 < x < x0 + w - 2.0 and y0 + 2.0 < y < y0 + h - 2.0:
                    return True
    return False


def compute_route(boxes, cols_of, parent, ppk, child, cfk, use):
    """Orthogonal route: a direct L-path when it is clear, else a channel in
    the gap between rows/columns so lines never cross a table card."""
    pbox, cbox = boxes[parent], boxes[child]
    pcx, pcy = _center(pbox)
    ccx, ccy = _center(cbox)
    py = _column_y(pbox, cols_of[parent], ppk)
    cy = _column_y(cbox, cols_of[child], cfk)
    dx, dy = ccx - pcx, ccy - pcy

    if abs(dx) >= abs(dy):
        if dx >= 0:
            p = (pbox[0] + pbox[2], py)
            q = (cbox[0], cy)
            op, oc = 1.0, -1.0
        else:
            p = (pbox[0], py)
            q = (cbox[0] + cbox[2], cy)
            op, oc = -1.0, 1.0
        out_p, out_c = (op, 0.0), (oc, 0.0)
        midx = (p[0] + q[0]) / 2.0
        direct = [p, q] if abs(py - cy) < 1.0 else [p, (midx, py), (midx, cy), q]
        if not path_hits_cards(direct, boxes, (parent, child)):
            return direct, out_p, out_c
        y_base = min(pbox[1], cbox[1]) - GAP_Y * 0.5
        key = ("H", round(y_base))
        k = use.get(key, 0)
        use[key] = k + 1
        y_ch = y_base - k * CHANNEL_STEP
        xe_p, xe_c = p[0] + op * CHANNEL_STUB, q[0] + oc * CHANNEL_STUB
        return [p, (xe_p, py), (xe_p, y_ch), (xe_c, y_ch), (xe_c, cy), q], out_p, out_c

    if dy >= 0:  # child above
        p = (pcx, pbox[1] + pbox[3])
        q = (ccx, cbox[1])
        op, oc = 1.0, -1.0
    else:        # child below
        p = (pcx, pbox[1])
        q = (ccx, cbox[1] + cbox[3])
        op, oc = -1.0, 1.0
    out_p, out_c = (0.0, op), (0.0, oc)
    midy = (p[1] + q[1]) / 2.0
    direct = [p, q] if abs(p[0] - q[0]) < 1.0 else [p, (p[0], midy), (q[0], midy), q]
    if not path_hits_cards(direct, boxes, (parent, child)):
        return direct, out_p, out_c
    col_right = pbox[0] + pbox[2]
    has_right = any(b[0] > col_right + 1.0 for b in boxes.values())
    x_base = col_right + GAP_X * 0.5 if has_right else pbox[0] - GAP_X * 0.5
    key = ("V", round(x_base))
    k = use.get(key, 0)
    use[key] = k + 1
    x_ch = x_base + (k * CHANNEL_STEP if has_right else -k * CHANNEL_STEP)
    y1, y2 = p[1] + op * CHANNEL_STUB, q[1] + oc * CHANNEL_STUB
    return [p, (pcx, y1), (x_ch, y1), (x_ch, y2), (ccx, y2), q], out_p, out_c


def draw_relationship(ax, pts, out_p, out_c):
    ax.add_patch(PathPatch(rounded_path(pts, 8.0), fill=False,
                           edgecolor=LINE_COLOR, lw=LINE_W, zorder=1.5))
    draw_one_marker(ax, pts[0], out_p)      # parent PK  -> "one"
    draw_many_marker(ax, pts[-1], out_c)    # child  FK  -> "many"


def draw_self_loop(ax, box, pcols, ppk, ccols, cfk, reach=30.0):
    x0, y0, w, h = box
    y_pk = _column_y(box, pcols, ppk)
    y_fk = _column_y(box, ccols, cfk)
    xr = x0 + w
    pts = [(xr, y_pk), (xr + reach, y_pk), (xr + reach, y_fk), (xr, y_fk)]
    ax.add_patch(PathPatch(rounded_path(pts, 8.0), fill=False,
                           edgecolor=LINE_COLOR, lw=LINE_W, zorder=1.5))
    draw_one_marker(ax, (xr, y_pk), (1.0, 0.0))
    draw_many_marker(ax, (xr, y_fk), (1.0, 0.0))

# --------------------------------------------------------------------------- #
# Source exports (Graphviz + Mermaid)
# --------------------------------------------------------------------------- #
def write_dot(path: str) -> None:
    """Graphviz DOT source using HTML-like labels and crow's-foot edges."""
    lines = [
        'digraph acadalerts {',
        '  graph [bgcolor="white", fontname="Helvetica", fontsize=18,',
        '         labelloc="t", label="Database schema: AcadAlert (local MySQL)"];',
        '  node [shape="none", fontname="Helvetica", fontsize=10];',
        '  edge [dir="both", arrowtail="tee", arrowhead="crow", color="#2b3440"];',
        '',
    ]
    for name, cols in TABLES:
        lines.append("  %s [label=<" % name)
        lines.append('    <TABLE BORDER="0" CELLBORDER="1" CELLSPACING="0" '
                     'CELLPADDING="4" BGCOLOR="white" COLOR="#2f6fd0">')
        lines.append('      <TR><TD BGCOLOR="#2f6fd0" ALIGN="LEFT">'
                     '<FONT COLOR="white"><B>%s</B></FONT></TD></TR>' % name)
        for cname, ctype, tag in cols:
            cell = "%s <FONT COLOR=\"#9aa7b8\">%s</FONT>" % (cname, ctype)
            if tag:
                cell += ' <FONT COLOR="#d9772e"><B>%s</B></FONT>' % tag
            lines.append('      <TR><TD ALIGN="LEFT">%s</TD></TR>' % cell)
        lines.append("    </TABLE>>];")
    lines.append("")
    for parent, _ppk, child, _cfk in RELATIONSHIPS:
        if parent == child:
            continue
        lines.append("  %s -> %s;" % (parent, child))
    lines.append("}")
    with open(path, "w", encoding="utf-8") as fh:
        fh.write("\n".join(lines) + "\n")


def write_mermaid(path: str) -> None:
    def mm_type(mysql_type: str) -> str:
        base = mysql_type.split("(")[0].strip().split()[0].lower()
        return base

    out = ["erDiagram"]
    for name, cols in TABLES:
        out.append("    %s {" % name)
        for cname, ctype, tag in cols:
            key = {"pk": "PK", "fk": "FK", "uq": "UK"}.get(tag, "")
            line = "        %s %s" % (mm_type(ctype), cname)
            if key:
                line += " " + key
            out.append(line)
        out.append("    }")
    for parent, _ppk, child, cfk in RELATIONSHIPS:
        out.append('    %s ||--o{ %s : "%s"' % (parent, child, cfk))
    with open(path, "w", encoding="utf-8") as fh:
        fh.write("\n".join(out) + "\n")


# --------------------------------------------------------------------------- #
# Main
# --------------------------------------------------------------------------- #
def main() -> None:
    here = os.path.dirname(os.path.abspath(__file__))
    out_png = os.path.join(here, "acadalerts_database_schema.png")
    out_dot = os.path.join(here, "acadalerts_database_schema.dot")
    out_mmd = os.path.join(here, "acadalerts_database_schema.mmd")

    name_w = max(text_width(c[0], NAME_FS, SANS) for _, cols in TABLES for c in cols)
    type_w = max(text_width(c[1], TYPE_FS, MONO) for _, cols in TABLES for c in cols)
    tags = sorted({c[2] for _, cols in TABLES for c in cols if c[2]})
    tag_w = max(text_width(t, TAG_FS, SANS, "bold") for t in tags)
    content_w = PAD_X + name_w + GAP_MID + type_w + GAP_TAG + tag_w + PAD_X
    header_name_w = max(text_width(n, HEADER_FS, SANS, "bold") for n, _ in TABLES)
    header_w = PAD_X + header_name_w + 10.0 + 14.0 + PAD_X
    card_w = max(content_w, header_w)

    rows = [TABLES[i:i + COLS] for i in range(0, len(TABLES), COLS)]
    row_h = [HEADER_H + max(len(cols) for _, cols in row) * ROW_H + CARD_BOTTOM
             for row in rows]
    grid_h = sum(row_h) + (len(rows) - 1) * GAP_Y
    grid_w = 2.0 * MARGIN + COLS * card_w + (COLS - 1) * GAP_X
    total_w, total_h = grid_w, MARGIN + TITLE_H + grid_h + MARGIN

    fig = plt.figure(figsize=(total_w / 72.0, total_h / 72.0), dpi=200)
    fig.patch.set_facecolor("white")
    ax = fig.add_axes([0.0, 0.0, 1.0, 1.0])
    ax.set_xlim(0.0, total_w)
    ax.set_ylim(0.0, total_h)
    ax.axis("off")

    top_y = total_h - MARGIN
    grid_top = top_y - TITLE_H

    boxes, cols_of = {}, {}
    for r, row in enumerate(rows):
        rtop = grid_top - sum(row_h[:r]) - r * GAP_Y
        for ci, (name, cols) in enumerate(row):
            x0 = MARGIN + ci * (card_w + GAP_X)
            ch = HEADER_H + len(cols) * ROW_H + CARD_BOTTOM
            boxes[name] = (x0, rtop - ch, card_w, ch)
            cols_of[name] = cols

    # connectors behind the cards
    use = {}
    for parent, ppk, child, cfk in RELATIONSHIPS:
        if parent == child:
            draw_self_loop(ax, boxes[parent], cols_of[parent], ppk, cols_of[child], cfk)
        else:
            pts, out_p, out_c = compute_route(boxes, cols_of, parent, ppk, child, cfk, use)
            draw_relationship(ax, pts, out_p, out_c)

    for name, cols in TABLES:
        draw_card(ax, boxes[name], name, cols, name_w, type_w, tag_w)

    ax.text(MARGIN, top_y, "Database schema: AcadAlert (local MySQL)",
            color=TITLE_COLOR, fontsize=TITLE_FS, family=SANS, fontweight="bold",
            va="top", ha="left", zorder=8)

    fig.savefig(out_png, dpi=200, facecolor="white")
    write_dot(out_dot)
    write_mermaid(out_mmd)

    print("Wrote:", out_png)
    print("Wrote:", out_dot)
    print("Wrote:", out_mmd)
    print("Canvas: %.0f x %.0f pt -> ~%d x %d px @ 200 dpi"
          % (total_w, total_h, int(total_w / 72.0 * 200), int(total_h / 72.0 * 200)))


if __name__ == "__main__":
    main()
