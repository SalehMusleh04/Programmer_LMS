import { useEffect, useState } from "react";
import { Link, useNavigate, useParams } from "react-router-dom";
import { createCourse, fetchCategories, fetchCourse, updateCourse } from "../api/coursesApi";
import "../styles/courses.css";

const emptyForm = { title: "", description: "", category_id: "", level: "beginner", thumbnail: "", price: "0" };

export default function CourseDetailsPricing() {
  const { courseId } = useParams();
  const navigate = useNavigate();
  const [form, setForm] = useState(emptyForm);
  const [categories, setCategories] = useState([]);
  const [state, setState] = useState({ loading: Boolean(courseId), saving: false, error: "", success: "" });
  const [fieldErrors, setFieldErrors] = useState({});

  useEffect(() => {
    const controller = new AbortController();
    fetchCategories(controller.signal).then(setCategories).catch(() => setState((current) => ({ ...current, error: "Unable to load categories." })));
    if (courseId) {
      fetchCourse(courseId, controller.signal).then((course) => {
        setForm({ title: course.title || "", description: course.description || "", category_id: String(course.category_id || ""), level: course.level || "beginner", thumbnail: course.thumbnail || "", price: String(course.price || "0") });
        setState((current) => ({ ...current, loading: false }));
      }).catch(() => setState((current) => ({ ...current, loading: false, error: "Course not found or unavailable." })));
    }
    return () => controller.abort();
  }, [courseId]);

  const change = (event) => setForm((current) => ({ ...current, [event.target.name]: event.target.value }));
  const submit = async (event) => {
    event.preventDefault();
    setState({ loading: false, saving: true, error: "", success: "" });
    setFieldErrors({});
    try {
      const payload = { ...form, category_id: Number(form.category_id), price: Number(form.price) };
      const course = courseId ? await updateCourse(courseId, payload) : await createCourse(payload);
      setState({ loading: false, saving: false, error: "", success: "Draft saved successfully." });
      if (!courseId) navigate("/instructor/courses/" + course.id + "/edit", { replace: true });
    } catch (error) {
      setState({ loading: false, saving: false, error: error.response?.data?.message || "Please review the form and try again.", success: "" });
      setFieldErrors(error.response?.data?.errors || {});
    }
  };

  if (state.loading) return <div className="instructor-state">Loading course details…</div>;
  return <div className="instructor-page course-editor"><header className="page-heading"><div><Link to="/instructor/courses">← My Courses</Link><small>COURSE DETAILS & PRICING</small><h1>{courseId ? "Edit draft course" : "Create a course"}</h1><p>Save your course as a draft. Publishing requires the approval workflow.</p></div></header>
    {state.error && <div className="instructor-state error" role="alert">{state.error}</div>}{state.success && <div className="instructor-state success" role="status">{state.success}</div>}
    <form onSubmit={submit} className="course-form"><section className="instructor-panel"><h2>Basic information</h2><label>Course title<input name="title" value={form.title} onChange={change} required maxLength={255} />{fieldErrors.title && <small className="field-error">{fieldErrors.title[0]}</small>}</label><label>Description<textarea name="description" value={form.description} onChange={change} rows="7" /></label><div className="form-grid"><label>Category<select name="category_id" value={form.category_id} onChange={change} required><option value="">Choose category</option>{categories.map((category) => <option value={category.id} key={category.id}>{category.name}</option>)}</select></label><label>Level<select name="level" value={form.level} onChange={change}><option value="beginner">Beginner</option><option value="intermediate">Intermediate</option><option value="advanced">Advanced</option></select></label></div></section>
      <section className="instructor-panel"><h2>Thumbnail and pricing</h2><label>Thumbnail URL<input type="url" name="thumbnail" value={form.thumbnail} onChange={change} placeholder="https://..." /></label>{form.thumbnail && <img className="thumbnail-preview" src={form.thumbnail} alt="Course thumbnail preview" />}</section>
      <section className="instructor-panel"><h2>Proposed price</h2><p className="form-help">This is a one-time course price. It remains a draft proposal until the course is approved.</p><label>Price<input type="number" name="price" min="0" max="999999.99" step="0.01" value={form.price} onChange={change} required />{fieldErrors.price && <small className="field-error">{fieldErrors.price[0]}</small>}</label></section>
      <div className="form-actions"><Link to="/instructor/courses">Cancel</Link><button className="primary-action" disabled={state.saving}>{state.saving ? "Saving…" : "Save draft"}</button></div>
    </form>
  </div>;
}
