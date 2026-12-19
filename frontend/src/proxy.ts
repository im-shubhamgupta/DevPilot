import { NextResponse, type NextRequest } from "next/server";

// Name must match SESSION_COOKIE in backend/.env.
const SESSION_COOKIE = "devpilot_session";

/**
 * Fast redirect for visitors without any session cookie. It only saves a round trip:
 * the real check is `/api/v1/auth/me` in AuthProvider and authorization in Laravel.
 */
export function proxy(request: NextRequest) {
  if (!request.cookies.has(SESSION_COOKIE)) {
    return NextResponse.redirect(new URL("/login", request.url));
  }
  return NextResponse.next();
}

export const config = {
  matcher: ["/dashboard/:path*", "/logbook/:path*"],
};
