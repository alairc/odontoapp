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

type Get<R, P = NoParams> = { parameters: P; requestBody?: never; responses: R };
type Send<B, R, P = NoParams> = { parameters: P; requestBody: Body<B>; responses: R };
type Bare<R, P = NoParams> = { parameters: P; requestBody?: never; responses: R };

export interface ApiPaths {
  '/me': { parameters: NoParams; get: Get<{ 200: Json<CurrentUserResponse> }> };
  '/auth/logout': { parameters: NoParams; post: Bare<{ 204: Empty }> };
}

/** Helpers kept for the next routes (requests with body and path parameters). */
export type { Body, Bare, Empty, Get, Json, NoParams, PathParams, Send };
