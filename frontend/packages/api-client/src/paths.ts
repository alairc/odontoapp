/**
 * Types of the API routes the screens use, in the shape openapi-typescript
 * generates. Written by hand until the OpenAPI document exists (T-056, T-118):
 * then this file gives way to the generated one, with the same names.
 */

type NoParams = { query?: never; header?: never; path?: never; cookie?: never };
type PathParams<P> = { query?: never; header?: never; path: P; cookie?: never };
type Json<T> = { headers: Record<string, unknown>; content: { 'application/json': T } };
type Empty = { headers: Record<string, unknown>; content?: never };
type Body<T> = { content: { 'application/json': T } };

export type UserKind = 'professional' | 'collaborator';
export type AgendaColorName = 'dark_green' | 'gray' | 'green' | 'blue' | 'yellow' | 'red';

/** GET /me */
export interface CurrentUser {
  id: string;
  name: string;
  email: string;
  kind: UserKind;
  titular: boolean;
  agenda_color: AgendaColorName | null;
  cro: { number: string; state: string } | null;
  clinic: { id: string; name: string };
}

export interface CurrentUserResponse {
  data: CurrentUser;
  meta: { time_zone: string };
}

/** GET /auth/captcha: proof of work of the login (D-032, RN-IAM-017). */
export interface CaptchaChallenge {
  challenge: string;
  difficulty: number;
  expires_at: string;
}

export interface LoginRequest {
  email: string;
  password: string;
  captcha?: { challenge: string; solution: string };
}

/** POST /invitations/inspect: what the invitation screen shows (RN-IAM-010). */
export interface InvitationView {
  name: string;
  email: string;
  kind: UserKind;
  titular: boolean;
  clinic_name: string;
  expires_at: string;
}

export interface AcceptInvitationRequest {
  token: string;
  password: string;
  password_confirmation: string;
}

type Get<R, P = NoParams> = { parameters: P; requestBody?: never; responses: R };
type Send<B, R, P = NoParams> = { parameters: P; requestBody: Body<B>; responses: R };
type Bare<R, P = NoParams> = { parameters: P; requestBody?: never; responses: R };

export interface ApiPaths {
  '/me': { parameters: NoParams; get: Get<{ 200: Json<CurrentUserResponse> }> };
  '/auth/logout': { parameters: NoParams; post: Bare<{ 204: Empty }> };
  '/auth/captcha': { parameters: NoParams; get: Get<{ 200: Json<{ data: CaptchaChallenge }> }> };
  '/auth/login': { parameters: NoParams; post: Send<LoginRequest, { 204: Empty }> };
  '/invitations/inspect': { parameters: NoParams; post: Send<{ token: string }, { 200: Json<{ data: InvitationView }> }> };
  '/invitations/accept': { parameters: NoParams; post: Send<AcceptInvitationRequest, { 201: Json<{ data: { user_id: string } }> }> };
}

/** Helpers kept for the next routes (requests with body and path parameters). */
export type { Body, Bare, Empty, Get, Json, NoParams, PathParams, Send };
