#!/usr/bin/env python
'''Generate the AcadAlert local-MySQL database-schema image with Graphviz.

Documentation-only tooling; it does NOT touch any application/system code.

Renders a compact, cluster-grouped ERD:
  * HTML-like two-column labels (Column Name | Data Type), blue header and white text
  * CELLPADDING=2 / CELLSPACING=2 so there is no wasted vertical space
  * splines=ortho, overlap=false, nodesep=0.8, ranksep=1.0 so edges run in the gaps
  * crow-foot notation: arrowtail=tee (one) to arrowhead=crow (many)

Usage:  py docs/diagrams/generate_database_schema_graphviz.py
Output: docs/diagrams/acadalerts_database_schema.png
'''

import os

_GRAPHVIZ_BIN = r'C:\Program Files\Graphviz\bin'
if os.path.isdir(_GRAPHVIZ_BIN):
    os.environ['PATH'] = _GRAPHVIZ_BIN + os.pathsep + os.environ.get('PATH', '')

from graphviz import Digraph

OUT_DIR = os.path.dirname(os.path.abspath(__file__))
OUT_NAME = 'acadalerts_database_schema'
SPLINES = 'ortho'

TABLES = [
    ('users', [
        ('id', 'BIGINT UNSIGNED', 'pk'),
        ('name', 'VARCHAR(255)', ''),
        ('email', 'VARCHAR(255)', 'uq'),
        ('email_verified_at', 'TIMESTAMP', ''),
        ('password', 'VARCHAR(255)', ''),
        ('role', 'ENUM', ''),
        ('is_active', 'TINYINT(1)', ''),
        ('remember_token', 'VARCHAR(100)', ''),
        ('created_at', 'TIMESTAMP', ''),
        ('updated_at', 'TIMESTAMP', ''),
    ]),
    ('risk_scores', [
        ('id', 'BIGINT UNSIGNED', 'pk'),
        ('student_id', 'BIGINT UNSIGNED', 'fk'),
        ('grading_period', 'ENUM', ''),
        ('school_year', 'VARCHAR(9)', ''),
        ('semester', 'ENUM', ''),
        ('risk_score', 'INT', ''),
        ('risk_level', 'ENUM', ''),
        ('ai_risk_level', 'VARCHAR(10)', ''),
        ('financial_status', 'VARCHAR(20)', ''),
        ('financial_balance', 'DECIMAL(10,2)', ''),
        ('financial_snapshot', 'JSON', ''),
        ('ai_explanation', 'TEXT', ''),
        ('risk_factors', 'JSON', ''),
        ('scoring_method', 'ENUM', ''),
        ('ai_response_raw', 'TEXT', ''),
        ('api_attempt_count', 'INT', ''),
        ('last_api_error', 'TEXT', ''),
        ('processing_status', 'ENUM', ''),
        ('created_at', 'TIMESTAMP', ''),
        ('updated_at', 'TIMESTAMP', ''),
    ]),
    ('risk_score_cache', [
        ('id', 'BIGINT UNSIGNED', 'pk'),
        ('block_id', 'BIGINT UNSIGNED', 'fk'),
        ('grading_period', 'VARCHAR(20)', ''),
        ('school_year', 'VARCHAR(9)', ''),
        ('payload', 'LONGTEXT', ''),
        ('created_at', 'TIMESTAMP', ''),
        ('updated_at', 'TIMESTAMP', ''),
    ]),
    ('risk_overrides', [
        ('id', 'BIGINT UNSIGNED', 'pk'),
        ('student_id', 'BIGINT UNSIGNED', 'fk'),
        ('original_risk_score_id', 'BIGINT UNSIGNED', 'fk'),
        ('overridden_by', 'BIGINT UNSIGNED', 'fk'),
        ('school_year', 'VARCHAR(9)', ''),
        ('semester', 'ENUM', ''),
        ('grading_period', 'ENUM', ''),
        ('original_risk_score', 'INT', ''),
        ('original_risk_level', 'ENUM', ''),
        ('new_risk_level', 'ENUM', ''),
        ('reason', 'TEXT', ''),
        ('created_at', 'TIMESTAMP', ''),
        ('updated_at', 'TIMESTAMP', ''),
    ]),
    ('intervention_recommendations', [
        ('id', 'BIGINT UNSIGNED', 'pk'),
        ('student_id', 'BIGINT UNSIGNED', 'fk'),
        ('grading_period', 'VARCHAR(20)', ''),
        ('school_year', 'VARCHAR(20)', ''),
        ('risk_factors', 'JSON', ''),
        ('suggested_actions', 'JSON', ''),
        ('generated_at', 'TIMESTAMP', ''),
        ('created_at', 'TIMESTAMP', ''),
        ('updated_at', 'TIMESTAMP', ''),
    ]),
    ('student_recommendation_tracking', [
        ('id', 'BIGINT UNSIGNED', 'pk'),
        ('student_id', 'BIGINT UNSIGNED', 'fk'),
        ('recommendation_id', 'BIGINT UNSIGNED', 'fk'),
        ('is_completed', 'TINYINT(1)', ''),
        ('completed_at', 'TIMESTAMP', ''),
        ('created_at', 'TIMESTAMP', ''),
        ('updated_at', 'TIMESTAMP', ''),
    ]),
    ('flags', [
        ('id', 'BIGINT UNSIGNED', 'pk'),
        ('student_id', 'BIGINT UNSIGNED', 'fk'),
        ('grading_period', 'ENUM', ''),
        ('school_year', 'VARCHAR(9)', ''),
        ('semester', 'ENUM', ''),
        ('flag_type', 'ENUM', ''),
        ('severity', 'ENUM', ''),
        ('message', 'TEXT', ''),
        ('is_acknowledged', 'TINYINT(1)', ''),
        ('escalated_to_counselor_at', 'TIMESTAMP', ''),
        ('consecutive_periods_count', 'INT', ''),
        ('created_at', 'TIMESTAMP', ''),
        ('updated_at', 'TIMESTAMP', ''),
    ]),
    ('escalations', [
        ('id', 'BIGINT UNSIGNED', 'pk'),
        ('student_id', 'BIGINT UNSIGNED', 'fk'),
        ('escalated_by', 'BIGINT UNSIGNED', 'fk'),
        ('case_id', 'BIGINT UNSIGNED', 'fk'),
        ('intervention_recommendation_id', 'BIGINT UNSIGNED', 'fk'),
        ('school_year', 'VARCHAR(9)', ''),
        ('semester', 'ENUM', ''),
        ('grading_period', 'ENUM', ''),
        ('notes', 'TEXT', ''),
        ('escalated_at', 'TIMESTAMP', ''),
        ('created_at', 'TIMESTAMP', ''),
        ('updated_at', 'TIMESTAMP', ''),
    ]),
    ('cases', [
        ('id', 'BIGINT UNSIGNED', 'pk'),
        ('student_id', 'BIGINT UNSIGNED', 'fk'),
        ('counselor_id', 'BIGINT UNSIGNED', 'fk'),
        ('escalated_by', 'BIGINT UNSIGNED', 'fk'),
        ('escalated_at', 'TIMESTAMP', ''),
        ('school_year', 'VARCHAR(9)', ''),
        ('semester', 'ENUM', ''),
        ('priority', 'ENUM', ''),
        ('status', 'ENUM', ''),
        ('risk_level_at_escalation', 'ENUM', ''),
        ('risk_score_at_escalation', 'INT', ''),
        ('intervention_recommendation', 'TEXT', ''),
        ('intervention_included', 'TINYINT(1)', ''),
        ('intervention_edited', 'TINYINT(1)', ''),
        ('intervention_source_id', 'BIGINT UNSIGNED', 'fk'),
        ('resolved_at', 'TIMESTAMP', ''),
        ('resolved_reason', 'TEXT', ''),
        ('reopened_from_case_id', 'BIGINT UNSIGNED', 'fk'),
        ('created_at', 'TIMESTAMP', ''),
        ('updated_at', 'TIMESTAMP', ''),
    ]),
    ('case_sessions', [
        ('id', 'BIGINT UNSIGNED', 'pk'),
        ('case_id', 'BIGINT UNSIGNED', 'fk'),
        ('session_date', 'DATE', ''),
        ('session_type', 'ENUM', ''),
        ('intervention_type', 'VARCHAR(20)', ''),
        ('notes', 'TEXT', ''),
        ('action_taken', 'TEXT', ''),
        ('follow_up_date', 'DATE', ''),
        ('status_after_session', 'ENUM', ''),
        ('created_at', 'TIMESTAMP', ''),
        ('updated_at', 'TIMESTAMP', ''),
    ]),
    ('alert_acknowledgments', [
        ('id', 'BIGINT UNSIGNED', 'pk'),
        ('student_id', 'BIGINT UNSIGNED', 'fk'),
        ('flag_id', 'BIGINT UNSIGNED', 'fk'),
        ('acknowledged_at', 'TIMESTAMP', ''),
        ('ip_address', 'VARCHAR(45)', ''),
        ('created_at', 'TIMESTAMP', ''),
        ('updated_at', 'TIMESTAMP', ''),
    ]),
    ('end_of_term_reports', [
        ('id', 'BIGINT UNSIGNED', 'pk'),
        ('department_id', 'BIGINT UNSIGNED', 'fk'),
        ('school_year', 'VARCHAR(9)', ''),
        ('semester', 'ENUM', ''),
        ('grading_period', 'ENUM', ''),
        ('period_number', 'TINYINT UNSIGNED', ''),
        ('total_monitored', 'INT UNSIGNED', ''),
        ('low_count', 'INT UNSIGNED', ''),
        ('moderate_count', 'INT UNSIGNED', ''),
        ('high_count', 'INT UNSIGNED', ''),
        ('low_percentage', 'DECIMAL(5,2)', ''),
        ('moderate_percentage', 'DECIMAL(5,2)', ''),
        ('high_percentage', 'DECIMAL(5,2)', ''),
        ('previous_grading_period', 'ENUM', ''),
        ('snapshot', 'LONGTEXT', ''),
        ('digest', 'CHAR(64)', ''),
        ('generated_by', 'BIGINT UNSIGNED', 'fk'),
        ('generated_at', 'TIMESTAMP', ''),
        ('is_shared', 'TINYINT(1)', ''),
        ('shared_roles', 'JSON', ''),
        ('shared_at', 'TIMESTAMP', ''),
        ('shared_by', 'BIGINT UNSIGNED', 'fk'),
        ('created_at', 'TIMESTAMP', ''),
        ('updated_at', 'TIMESTAMP', ''),
    ]),
    ('audit_logs', [
        ('id', 'BIGINT UNSIGNED', 'pk'),
        ('user_id', 'BIGINT UNSIGNED', 'fk'),
        ('action', 'VARCHAR(100)', ''),
        ('model_type', 'VARCHAR(100)', ''),
        ('model_id', 'BIGINT UNSIGNED', ''),
        ('old_values', 'JSON', ''),
        ('new_values', 'JSON', ''),
        ('ip_address', 'VARCHAR(45)', ''),
        ('created_at', 'TIMESTAMP', ''),
        ('updated_at', 'TIMESTAMP', ''),
    ]),
]

RELATIONSHIPS = [
    ('users', 'risk_overrides'),
    ('users', 'escalations'),
    ('users', 'cases'),
    ('users', 'end_of_term_reports'),
    ('users', 'audit_logs'),
    ('risk_scores', 'risk_overrides'),
    ('intervention_recommendations', 'student_recommendation_tracking'),
    ('intervention_recommendations', 'escalations'),
    ('intervention_recommendations', 'cases'),
    ('cases', 'escalations'),
    ('cases', 'case_sessions'),
    ('cases', 'cases'),
    ('flags', 'alert_acknowledgments'),
]

CLUSTERS = [
    ('cluster_risk', 'Risk Assessment', ['risk_scores', 'risk_score_cache', 'risk_overrides']),
    ('cluster_governance', 'Governance and Audit', ['users', 'escalations', 'audit_logs']),
    ('cluster_cases', 'Case Management', ['cases', 'case_sessions', 'alert_acknowledgments']),
    ('cluster_interventions', 'Interventions', ['intervention_recommendations', 'student_recommendation_tracking', 'flags']),
    ('cluster_reporting', 'Reporting', ['end_of_term_reports']),
]

COLS = dict(TABLES)
Q = chr(34)


def html_label(name, cols):
    out = []
    out.append(f'<TABLE BORDER={Q}1{Q} CELLBORDER={Q}0{Q} CELLSPACING={Q}2{Q} CELLPADDING={Q}2{Q} BGCOLOR={Q}white{Q} COLOR={Q}#2f6fd0{Q}>')
    out.append(f'<TR><TD COLSPAN={Q}2{Q} ALIGN={Q}LEFT{Q} BGCOLOR={Q}#2f6fd0{Q}><FONT COLOR={Q}white{Q}><B>{name}</B></FONT></TD></TR>')
    for col, typ, tag in cols:
        out.append('<HR/>')
        cell = f'<FONT COLOR={Q}#8a94a6{Q}>{typ}</FONT>'
        if tag:
            cell = cell + f' <FONT COLOR={Q}#d9772e{Q}><B>{tag}</B></FONT>'
        out.append(f'<TR><TD ALIGN={Q}LEFT{Q}>{col}</TD><TD ALIGN={Q}RIGHT{Q}>{cell}</TD></TR>')
    out.append('</TABLE>')
    return '<' + ''.join(out) + '>'


def build():
    g = Digraph('acadalerts', format='png')
    g.attr(rankdir='LR', splines=SPLINES, overlap='false', nodesep='0.8',
           ranksep='1.0', compound='true', bgcolor='white', dpi='200',
           fontname='Helvetica', fontsize='20', labelloc='t',
           label='Database schema: AcadAlert (local MySQL)')
    g.attr('node', shape='plaintext', fontname='Helvetica', fontsize='10', margin='0')
    g.attr('edge', dir='both', arrowtail='tee', arrowhead='crow',
           color='#2b3440', penwidth='1.2')
    for cname, clabel, members in CLUSTERS:
        with g.subgraph(name=cname) as c:
            c.attr(label=clabel, style='rounded', color='#c2cddd',
                   fontcolor='#475569', fontsize='12', margin='12')
            for tname in members:
                c.node(tname, label=html_label(tname, COLS[tname]))
    for parent, child in RELATIONSHIPS:
        g.edge(parent, child)
    return g


def main():
    g = build()
    out = g.render(filename=OUT_NAME, directory=OUT_DIR, cleanup=False)
    print('Wrote:', out)
    print('Wrote:', os.path.join(OUT_DIR, OUT_NAME + '.gv'))


if __name__ == '__main__':
    main()
