"""
grader.py

Grade given answers to questions using an LLM-as-a-judge approach via Azure OpenAI.
It compares given answers to ground truth answers for factual correctness, optionally fetching the answers from an external custom API.
Results are written to an output CSV file, and a summary of correct/incorrect answers is printed.

Usage:
    python grader.py <input_csv> <output_csv>

Environment variables required:
    AZURE_OPENAI_ENDPOINT, OPENAI_API_KEY, API_VERSION_GA, MODEL, ANSWER_API

Input CSV columns:
    - Question
    - Ground Truth
    - Answer (optional, will be used if provided; otherwise fetched from ANSWER_API)

Output CSV columns:
    - Question
    - Ground Truth
    - Answer
    - Correctness
"""

import argparse
import csv
import json
import os
import textwrap
from pprint import pprint
from typing import Dict

import requests
from dotenv import load_dotenv
from openai import AzureOpenAI

# read environment variables from a .env file
load_dotenv(override=True)


class Grader:
    """LLM answer grader"""

    correctness_instructions = textwrap.dedent(
        """You are a teacher grading a quiz. You will be given a QUESTION, the GROUND TRUTH (correct) ANSWER, and the STUDENT ANSWER. Here is the grade criteria to follow:
        (1) Grade the student answers based ONLY on their factual accuracy relative to the GROUND TRUTH ANSWER. Pay special attention that numbers match between the GROUND TRUTH ANSWER and the STUDENT ANSWER.
        (2) Ensure that the student answer does not contain any conflicting statements.
        (3) It is OK if the student answer contains more information than the GROUND TRUTH ANSWER, as long as it is factually accurate relative to the GROUND TRUTH ANSWER.

        Explain your reasoning in a step-by-step manner to ensure your reasoning and conclusion are correct. Avoid simply stating the correct answer at the outset.

        Return your response in JSON format with two keys:
        {
            "is_correct": A boolean (true/false) indicating whether the STUDENT ANSWER is correct based on the criteria above,
            "explanation": The detailed explanation of your reasoning in a step-by-step manner.
        }
        """
    )

    def __init__(self, endpoint: str, apikey: str, api_version: str, model: str) -> None:
        self.client = AzureOpenAI(
            azure_endpoint=endpoint,
            api_key=apikey,
            api_version=api_version,
        )
        self.model = model

    def grade(self, question: str, answer: str, ground_truth: str) -> Dict[str, bool | str]:
        """
        Grades a student's answer against the ground truth and returns a dictionary with the grading result.

        Args:
            question (str): The question being graded.
            answer (str): The student's answer.
            ground_truth (str): The correct answer.

        Returns:
            dict[str, Any]: A dictionary with the following keys:
                - "is_correct" (bool): True if the student's answer is correct, False otherwise.
                - "explanation" (str): Explanation for the grading decision.
        """

        prompt = textwrap.dedent(
            f"""QUESTION: {question}

                GROUND TRUTH ANSWER: {ground_truth}

                STUDENT ANSWER: {answer}
                """
        )

        if answer.strip() == "":
            if ground_truth.strip() == "":
                return {
                    "is_correct": True,
                    "explanation": "No answer received for this query, but none expected.",
                }
            return {
                "is_correct": False,
                "explanation": "No answer received for this query.",
            }

        response = self.client.chat.completions.create(
            messages=[
                {
                    "role": "system",
                    "content": self.correctness_instructions,
                },
                {
                    "role": "user",
                    "content": prompt,
                },
            ],
            max_completion_tokens=13107,
            temperature=0,
            model=self.model,
        )

        content = response.choices[0].message.content or ""
        try:
            return json.loads(content)
        except json.JSONDecodeError:
            raise

def grade_from_csv(input_csv: str, output_csv: str, verbosity: str) -> float:
    """
    Grades answers from an input CSV and writes results to an output CSV.

    Reads questions, ground truths, and answers (or fetches answers if missing).
    Uses Grader to assess correctness and prints a summary.
    """
    grader = Grader(
        os.environ["AZURE_OPENAI_ENDPOINT"],
        os.environ["OPENAI_API_KEY"],
        os.environ["API_VERSION_GA"],
        os.environ["MODEL"],
    )

    answer_api = os.environ["ANSWER_API"]

    summary_num_correct = 0
    summary_num_incorrect = 0

    with open(input_csv, encoding="utf-8") as infile, open(output_csv, "w", newline="") as outfile:
        reader = csv.DictReader(infile)
        fieldnames = ["Question", "Ground Truth", "Answer", "Correctness"]
        writer = csv.DictWriter(outfile, fieldnames=fieldnames)
        writer.writeheader()

        for data in reader:
            question = data["Question"]
            ground_truth = data["Ground Truth"]
            answer = data.get("Answer", "")

            if not answer:
                # Fetch answer from custom answer API if not provided in CSV
                response = requests.get(answer_api, params={"query": question})
                if (
                    response.ok
                    and response.json().get("hasInformation")
                ):
                    answer = response.json().get("answer", "")

            result = None
            i = 0
            while result is None and i < 3:
                try:
                    result = grader.grade(question, answer, ground_truth)
                except json.JSONDecodeError as e:
                    if verbosity == "debug":
                        print(f"Error grading question: {question}")
                        print(f"Invalid JSON as response: {e}")
                        print("Retrying...")
                    i += 1
            else:
                if result is None:
                    print(f"Failed to grade question after 3 attempts: {question}")
                    result = {
                        "is_correct": False,
                        "explanation": "Grading failed after multiple attempts.",
                    }

            grade = result["is_correct"]
            explanation = result["explanation"]

            result_row = {
                "Question": question,
                "Ground Truth": ground_truth,
                "Answer": answer,
                "Correctness": grade,
            }

            writer.writerow(result_row)

            if grade:
                summary_num_correct += 1
            else:
                summary_num_incorrect += 1

            if verbosity == "debug" or not grade:
                pprint(result_row, sort_dicts=False)
                print()
                print(explanation)
                print("\n---")

    num_total = summary_num_correct + summary_num_incorrect
    print(
        f"Summary: {summary_num_correct}/{num_total} correct, {summary_num_incorrect}/{num_total} incorrect\n\n"
    )
    return summary_num_correct / num_total if num_total > 0 else 0


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description="Grade answers using LLM.")
    parser.add_argument("input", help="Path to input CSV file")
    parser.add_argument("-o", "--output", help="Path to output CSV file", default='graded_output.csv', nargs='?')
    parser.add_argument("-v", "--verbosity", help="Verbosity level", default='info', choices=['debug', 'info'], nargs='?')
    parser.add_argument("-t", "--threshold", help="Threshold for passing ratio", default=0.83, type=float, nargs='?')
    args = parser.parse_args()

    ratio_correct = grade_from_csv(args.input, args.output, verbosity=args.verbosity)

    # Exit with error code if ratio of correct answers is below threshold
    if ratio_correct < args.threshold:
        exit(1)
    else:
        exit(0)
