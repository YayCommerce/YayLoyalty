import { HandoverStatus } from './handover-status';

/** One workflow in a "Improve with YayMatik" dialog: who sends its email, that one is active, or a template to start from. */
export type WorkflowLine =
  | { kind: 'status'; status: HandoverStatus; triggerActive: boolean; workflowsUrl: string }
  | { kind: 'active'; url: string }
  | { kind: 'template'; url: string };

/** `attention`: its workflow is active but can't send. `active`: a workflow runs on the trigger, handed the email or not. */
export function toLineState(line: WorkflowLine): 'none' | 'active' | 'attention' | 'inactive' {
  if (line.kind === 'template') return 'none';
  if (line.kind === 'active' || line.status.kind === 'sent') return 'active';
  if (line.status.kind === 'stalled') return 'attention';

  return line.triggerActive ? 'active' : 'inactive';
}

/** A workflow with no email of YayLoyalty's to take over: an active one on its trigger, else its template. */
export function toTriggerLine(active: boolean, workflowsUrl: string, templateUrl: string): WorkflowLine {
  return active ? { kind: 'active', url: workflowsUrl } : { kind: 'template', url: templateUrl };
}
