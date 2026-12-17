export default function redirectByRole(user) {
  if (user.role === "admin") return "/admin";
  if (user.role === "instructor") {
    return user.status === "pending" ? "/pending" : "/instructor";
  }
  return "/";
}