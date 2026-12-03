import '../css/app.css';
import { greet } from './shared.js';

document.documentElement.dataset.greeting = greet('app');
