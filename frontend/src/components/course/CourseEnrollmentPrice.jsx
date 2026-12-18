import { useEffect, useState } from "react";
import { useSelector } from "react-redux";
import api from "../../api/axios";
import ProgressCircle from "./ProgressCircle";

let pendingRequest;
let pendingToken;

function getEnrollments(token) {
  if (!pendingRequest || pendingToken !== token) {
    pendingToken = token;
    const request = api.get("/my-courses");
    pendingRequest = request;
    request.finally(() => {
      if (pendingRequest === request) pendingRequest = null;
    }).catch(() => {});
  }
  return pendingRequest;
}

export default function CourseEnrollmentPrice({ course }) {
  const { user, token } = useSelector((state) => state.auth);
  const [enrollment, setEnrollment] = useState(null);
  const [owner, setOwner] = useState(null);
  const [error, setError] = useState(false);

  useEffect(() => {
    let active = true;
    setEnrollment(null);
    setOwner(null);
    setError(false);
    if (user?.role === "student" && token) {
      getEnrollments(token).then(({ data }) => {
        if (active) {
          setEnrollment(data.find((item) => String(item.course_id) === String(course.id)) || null);
          setOwner(token);
        }
      }).catch(() => { if (active) setError(true); });
    }
    return () => { active = false; };
  }, [user?.role, token, course.id]);

  if (user?.role === "student" && token && error) return <small>Progress unavailable</small>;
  if (user?.role === "student" && token && owner !== token) return <small>Checking enrollment...</small>;

  if (user?.role === "student" && token && owner === token && enrollment) {
    return <ProgressCircle value={enrollment.progress_percent} />;
  }

  return <span className={`course-price ${course.is_free ? "free" : ""}`}>
    {course.is_free ? "Free" : `$${course.price}`}
  </span>;
}
