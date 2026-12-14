#!/usr/bin/env python
"""Generate a professional, publication-quality ERD (crow's-foot notation) of the
AcadAlert *local MySQL* tables using **Graphviz** (HTML-like labels).

DOCUMENTATION-ONLY. This script only writes the PNG image; it never touches any
application / system code, migrations, views, controllers or CSS.

It fixes the two issues of the earlier generation:
  * massive empty space inside the table boxes  ->  compact HTML-like labels
    using CELLPADDING="2" / CELLSPACING="2" so every row tightly hugs its text.
  * connection lines crossing over tables       ->  overlap=false with
    splines=polyline, plus nodesep=0.7 / ranksep=0.8 and logical grouping of
    related tables so edges route cleanly and stay short.

Style: rounded rectangles with a solid blue header (white text); each row is two
columns: [Column Name] and [Data Type]. Edges use true
crow's-foot notation (tee = "one" at the parent PK, crow = "many" at the child FK).

Scope (local MySQL only):
    users, risk_scores, risk_score_cache, risk_overrides,
    intervention_recommendations, student_recommendation_tracking, flags,
    escalations, cases, case_sessions, alert_acknowledgments,
    end_of_term_reports, audit_logs
(Laravel infrastructure tables and Mock API collections are excluded; Mock API
referencing columns are just shown with their migration data type.)

Usage:
    py docs/diagrams/generate_database_schema_graphviz.py

Output:
    docs/diagrams/acadalerts_database_schema.png   (the only file written)
"""

from __future__ import annotations

import os


def _ensure_graphviz_on_path() -> None:
    """Make a winget/manual Graphviz install discoverable without a shell tweak."""
    for cand in (r"C:\Program Files\Graphviz\bin",
                 r"C:\Program Files (x86)\Graphviz\bin"):
        if os.path.isdir(cand):
            parts = os.environ.get("PATH", "").split(os.pathsep)
            if cand not in parts:
                os.environ["PATH"] = cand + os.pathsep + os.environ.get("PATH", "")


_ensure_graphviz_on_path()

import graphviz  # noqa: E402  (import after PATH fix on purpose)

# --------------------------------------------------------------------------- #
# Style
# --------------------------------------------------------------------------- #
HEADER_BG = "#2f6fd0"      # solid blue header fill
BORDER_COLOR = "#2f6fd0"   # card border (matches header)
ROW_LINE = "#e2e8f0"       # thin row separator
NAME_COLOR = "#1d2430"     # column name
TYPE_COLOR = "#8b93a1"     # data type (muted grey)
TAG_COLOR = "#d9772e"      # pk / fk / uq tag (orange)
EDGE_COLOR = "#4b5563"     # connector lines

FIRST_COL_WIDTH = 150      # points: min width of the "column name" cell
TITLE = "Database schema: AcadAlert (local MySQL)"
DPI = 200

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

